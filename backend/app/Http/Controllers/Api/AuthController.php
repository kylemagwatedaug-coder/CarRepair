<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\LoginRequest;
use App\Http\Requests\Api\RegisterStaffAccountRequest;
use App\Mail\PasswordResetCodeMail;
use App\Models\User;
use App\Models\WorkshopSetting;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

class AuthController extends Controller
{
    public function registerStaffAccount(RegisterStaffAccountRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = User::create([
            'name' => trim($data['name']),
            'email' => strtolower(trim($data['email'])),
            'password' => $data['password'],
            'role' => $data['role'],
            'is_active' => false,
            'registration_status' => 'pending',
        ]);

        return response()->json([
            'message' => 'Your account request was submitted. An administrator must approve it before you can log in.',
            'data' => ['id' => $user->id, 'registration_status' => $user->registration_status],
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $data = $request->validated();
        $identifier = trim((string) ($data['login'] ?? $data['email'] ?? ''));
        $user = $this->resolveUserByIdentifier($identifier);

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        if ($user->registration_status === 'pending') {
            return response()->json(['message' => 'Your account is waiting for administrator approval.'], 403);
        }

        if ($user->registration_status === 'rejected') {
            return response()->json(['message' => 'This account request was not approved. Please contact the workshop administrator.'], 403);
        }

        if (! $user->is_active) {
            return response()->json(['message' => 'Account is inactive.'], 403);
        }

        $remember = (bool) ($data['remember'] ?? false);
        $expiresAt = $remember ? now()->addDays(30) : now()->addHours(12);

        return response()->json([
            'token' => $user->createToken('carrepair-web', ['*'], $expiresAt)->plainTextToken,
            'remember' => $remember,
            'expires_at' => $expiresAt->toIso8601String(),
            'redirect_to' => $this->dashboardPathForRole($user->role),
            'permissions' => WorkshopSetting::permissionsForRole($user->role),
            'user' => $user,
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('employee');

        return response()->json([
            'user' => $user,
            'redirect_to' => $this->dashboardPathForRole($user->role),
            'permissions' => WorkshopSetting::permissionsForRole($user->role),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out']);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Current password is incorrect.'],
            ]);
        }

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        return response()->json(['message' => 'Password updated successfully.']);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:150'],
        ]);

        $email = strtolower(trim($validated['email']));
        $user = User::whereRaw('LOWER(email) = ?', [$email])
            ->where('is_active', true)
            ->first();

        $mailer = (string) config('mail.default', 'log');

        if ($user) {
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => strtolower($user->email)],
                [
                    'token' => Hash::make($code),
                    'created_at' => now(),
                ]
            );

            try {
                Mail::to($user->email)->send(new PasswordResetCodeMail($user, $code));
            } catch (Throwable) {
                // Do not leak internal mail transport details on public endpoint
            }
        }

        return response()->json([
            'message' => 'If an active staff account matches that email, a 6-digit reset code has been sent.',
            'mail_driver' => $mailer,
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:150'],
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $email = strtolower(trim($validated['email']));
        $record = DB::table('password_reset_tokens')->where('email', $email)->first();

        if (! $record || ! $record->created_at) {
            throw ValidationException::withMessages([
                'code' => ['Invalid or expired password reset code.'],
            ]);
        }

        $createdAt = Carbon::parse($record->created_at);
        if ($createdAt->addMinutes(60)->isPast() || ! Hash::check($validated['code'], $record->token)) {
            throw ValidationException::withMessages([
                'code' => ['Invalid or expired password reset code.'],
            ]);
        }

        $user = User::whereRaw('LOWER(email) = ?', [$email])
            ->where('is_active', true)
            ->first();

        if (! $user) {
            throw ValidationException::withMessages([
                'email' => ['Unable to reset password for this account.'],
            ]);
        }

        $user->tokens()->delete();
        DB::table('password_reset_tokens')->where('email', $email)->delete();

        return response()->json([
            'message' => 'Password has been reset successfully. You may now sign in.',
        ]);
    }

    private function resolveUserByIdentifier(string $identifier): ?User
    {
        if ($identifier === '') {
            return null;
        }

        $lower = strtolower($identifier);

        $byEmail = User::with('employee')
            ->whereRaw('LOWER(email) = ?', [$lower])
            ->first();

        if ($byEmail) {
            return $byEmail;
        }

        $byNameMatches = User::with('employee')
            ->whereRaw('LOWER(name) = ?', [$lower])
            ->limit(2)
            ->get();

        if ($byNameMatches->count() === 1) {
            return $byNameMatches->first();
        }

        if (! str_contains($lower, '@')) {
            $byPrefixMatches = User::with('employee')
                ->whereRaw('LOWER(email) LIKE ?', [$lower.'@%'])
                ->limit(2)
                ->get();

            if ($byPrefixMatches->count() === 1) {
                return $byPrefixMatches->first();
            }
        }

        return null;
    }

    private function dashboardPathForRole(string $role): string
    {
        if (in_array($role, ['admin', 'manager'], true)) {
            return '/admin/dashboard';
        }

        if ($role === 'mechanic') {
            return '/mechanic/dashboard';
        }

        return '/staff/dashboard';
    }
}
