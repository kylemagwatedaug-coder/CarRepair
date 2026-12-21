<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Models\AuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class BackupController extends ApiController
{
    private const FORMAT = 'carrepair-database-backup';
    private const TABLES = [
        'users', 'employees', 'customers', 'vehicles', 'services', 'suppliers', 'parts',
        'repair_orders', 'repair_order_services', 'repair_order_parts', 'invoices', 'payments',
        'payment_reversals', 'stock_adjustments', 'workshop_settings', 'appointment_waitlist',
        'parts_requests', 'repair_work_sessions', 'repair_photos', 'reminder_deliveries', 'audit_logs',
    ];

    public function download(Request $request): StreamedResponse
    {
        abort_unless($request->user()->hasRole('admin'), 403);
        $snapshot = DB::transaction(function (): array {
            $tables = [];
            foreach (self::TABLES as $name) {
                if (Schema::hasTable($name)) $tables[$name] = DB::table($name)->get()->map(fn ($row) => (array) $row)->all();
            }
            $photoFiles = [];
            foreach ($tables['repair_photos'] ?? [] as $photo) {
                if (! Storage::disk()->exists($photo['path'])) {
                    throw ValidationException::withMessages(['backup' => ["Photo file is missing for repair photo {$photo['id']}."]]);
                }
                $photoFiles[(string) $photo['id']] = base64_encode(Storage::disk()->get($photo['path']));
            }
            return [
                'format' => self::FORMAT,
                'version' => 1,
                'generated_at' => now()->toIso8601String(),
                'tables' => $tables,
                'photo_files' => $photoFiles,
            ];
        });

        $filename = 'carrepair-backup-'.now()->format('Ymd-His').'.json';
        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'downloaded DatabaseBackup',
            'subject_type' => 'DatabaseBackup',
            'details' => ['record_count' => array_sum(array_map('count', $snapshot['tables'])), 'generated_at' => $snapshot['generated_at']],
            'ip_address' => $request->ip(),
        ]);
        return response()->streamDownload(function () use ($snapshot): void {
            echo json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }, $filename, ['Content-Type' => 'application/json']);
    }

    public function restore(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasRole('admin'), 403);
        $data = $request->validate([
            'backup_file' => ['required', 'file', 'mimes:json', 'max:102400'],
            'confirmation' => ['required', Rule::in(['RESTORE'])],
        ]);

        try {
            $backup = json_decode(file_get_contents($data['backup_file']->getRealPath()), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw ValidationException::withMessages(['backup_file' => ['The backup is not valid JSON.']]);
        }
        if (($backup['format'] ?? null) !== self::FORMAT || ($backup['version'] ?? null) !== 1 || ! is_array($backup['tables'] ?? null)) {
            throw ValidationException::withMessages(['backup_file' => ['This is not a supported CarRepair backup file.']]);
        }

        $tables = $backup['tables'];
        $photoFiles = $backup['photo_files'] ?? [];
        if (! is_array($photoFiles)) throw ValidationException::withMessages(['backup_file' => ['Backup photo data is invalid.']]);
        $columnsByTable = [];
        $rowCount = 0;
        $mediaBytes = 0;
        foreach (self::TABLES as $table) {
            if (! array_key_exists($table, $tables) || ! is_array($tables[$table]) || ! Schema::hasTable($table)) {
                throw ValidationException::withMessages(['backup_file' => ["Backup is missing required table data: {$table}."]]);
            }
            $columnsByTable[$table] = Schema::getColumnListing($table);
            foreach ($tables[$table] as $row) {
                if (! is_array($row) || array_diff(array_keys($row), $columnsByTable[$table]) !== []) {
                    throw ValidationException::withMessages(['backup_file' => ["Backup contains invalid rows for {$table}."]]);
                }
                $rowCount++;
                if ($rowCount > 300000) throw ValidationException::withMessages(['backup_file' => ['Backup contains too many records to restore safely.']]);
            }
        }
        if (array_diff(array_keys($tables), self::TABLES) !== []) {
            throw ValidationException::withMessages(['backup_file' => ['Backup contains unknown tables.']]);
        }
        $photoIds = array_map(fn (array $photo) => (string) $photo['id'], $tables['repair_photos']);
        foreach ($photoFiles as $photoId => $encoded) {
            $decoded = is_string($encoded) ? base64_decode($encoded, true) : false;
            if (! in_array((string) $photoId, $photoIds, true) || $decoded === false) {
                throw ValidationException::withMessages(['backup_file' => ['Backup contains invalid photo data.']]);
            }
            $mediaBytes += strlen($decoded);
            if ($mediaBytes > 80 * 1024 * 1024) throw ValidationException::withMessages(['backup_file' => ['Backup photo data exceeds the restore limit.']]);
        }
        foreach ($tables['repair_photos'] as $photo) {
            if (! str_starts_with($photo['path'], 'repair-photos/') || str_contains($photo['path'], '..') || ! array_key_exists((string) $photo['id'], $photoFiles)) {
                throw ValidationException::withMessages(['backup_file' => ['Backup is missing or has an invalid repair photo.']]);
            }
        }

        $oldPhotoPaths = DB::table('repair_photos')->pluck('path')->all();
        Schema::disableForeignKeyConstraints();
        try {
            $actorName = $request->user()->name;
            DB::transaction(function () use ($tables, $actorName): void {
                foreach (array_reverse(self::TABLES) as $table) DB::table($table)->delete();
                if (Schema::hasTable('personal_access_tokens')) DB::table('personal_access_tokens')->delete();
                foreach (self::TABLES as $table) {
                    foreach (array_chunk($tables[$table], 500) as $chunk) {
                        DB::table($table)->insert($chunk);
                    }
                }
                DB::table('audit_logs')->insert([
                    'user_id' => null,
                    'action' => 'restored database backup',
                    'subject_type' => 'DatabaseBackup',
                    'subject_id' => null,
                    'details' => json_encode(['restored_records' => array_sum(array_map('count', $tables)), 'restored_by' => $actorName]),
                    'ip_address' => request()->ip(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }
        foreach ($tables['repair_photos'] as $photo) {
            if (! Storage::disk()->put($photo['path'], base64_decode($photoFiles[(string) $photo['id']], true))) {
                throw new \RuntimeException('Backup restored, but a repair photo could not be written to configured storage.');
            }
        }
        $newPhotoPaths = array_column($tables['repair_photos'], 'path');
        foreach (array_diff($oldPhotoPaths, $newPhotoPaths) as $path) Storage::disk()->delete($path);

        return response()->json(['message' => 'Backup restored successfully. All users should sign in again.', 'restored_records' => $rowCount]);
    }
}
