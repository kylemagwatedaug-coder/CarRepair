import { vehicleMakes, vehicleModelsByMake } from '@/config/vehicleCatalog'

export function formatCurrency(value) {
  return new Intl.NumberFormat('en-PH', {
    style: 'currency',
    currency: 'PHP',
    maximumFractionDigits: 2,
  }).format(Number(value || 0))
}

export function formatDate(value) {
  if (!value) return '—'
  return String(value).slice(0, 10)
}

export const REPAIR_STATUSES = [
  'Pending',
  'Confirmed',
  'Diagnosing',
  'Waiting Approval',
  'In Progress',
  'Quality Check',
  'Ready for Pickup',
  'Completed',
  'Cancelled',
]

export function formatInvoiceStatus(status) {
  return status === 'Partially Paid' ? 'Partial' : (status || '—')
}

export const INVOICE_STATUSES = ['Unpaid', 'Partially Paid', 'Paid', 'Void']
export const PAYMENT_METHODS = ['Cash', 'GCash', 'Card', 'Bank Transfer']
export const USER_ROLES = [
  { value: 'admin', label: 'Admin' },
  { value: 'manager', label: 'Manager' },
  { value: 'service_advisor', label: 'Service Advisor' },
  { value: 'cashier', label: 'Cashier' },
  { value: 'mechanic', label: 'Mechanic' },
  { value: 'staff', label: 'Staff' },
]

export const moduleDefinitions = {
  employees: {
    desc: 'Manage staff profiles, job positions, and login accounts.',
    tabs: [
      {
        key: 'employees',
        label: 'Employees',
        endpoint: '/employees',
        createLabel: 'Add employee',
        createRoles: ['admin', 'manager'],
        editRoles: ['admin', 'manager'],
        deleteRoles: ['admin', 'manager'],
        columns: [
          { key: 'full_name', label: 'Employee', subKey: 'email' },
          { key: 'position', label: 'Position' },
          { key: 'phone', label: 'Phone' },
          { key: 'hire_date', label: 'Hire Date', format: formatDate },
          { key: 'status', label: 'Status', badge: true },
        ],
        fields: [
          { name: 'full_name', label: 'Full Name', type: 'text', required: true },
          { name: 'email', label: 'Email', type: 'email', required: true },
          { name: 'phone', label: 'Phone', type: 'text' },
          {
            name: 'position',
            label: 'Position',
            type: 'select-or-custom',
            required: true,
            options: [
              { value: 'Oil Change Mechanic', label: 'Oil Change Mechanic' },
              { value: 'Brake Repair Mechanic', label: 'Brake Repair Mechanic' },
              { value: 'Engine Repair Mechanic', label: 'Engine Repair Mechanic' },
              { value: 'Tire and Wheel Services Mechanic', label: 'Tire and Wheel Services Mechanic' },
              { value: 'Electrical Repair Mechanic', label: 'Electrical Repair Mechanic' },
              { value: 'General Maintenance Mechanic', label: 'General Maintenance Mechanic' },
              { value: 'Service Advisor', label: 'Service Advisor' },
              { value: 'Cashier', label: 'Cashier' },
            ],
          },
          { name: 'hire_date', label: 'Hire Date', type: 'date' },
          {
            name: 'status',
            label: 'Status',
            type: 'select',
            required: true,
            default: 'Active',
            options: [
              { value: 'Active', label: 'Active' },
              { value: 'Inactive', label: 'Inactive' },
            ],
          },
        ],
      },
      {
        key: 'users',
        label: 'User Accounts',
        endpoint: '/users',
        createLabel: 'Create user account',
        allowedRoles: ['admin', 'manager'],
        createRoles: ['admin', 'manager'],
        editRoles: ['admin', 'manager'],
        deleteRoles: ['admin', 'manager'],
        columns: [
          { key: 'name', label: 'Account Name', subKey: 'email' },
          { key: 'role', label: 'Role', badge: true },
          { key: 'employee.full_name', label: 'Linked Employee' },
          {
            key: 'is_active',
            label: 'Status',
            render: (row) => row.registration_status === 'pending'
              ? 'Pending approval'
              : row.registration_status === 'rejected'
                ? 'Rejected'
                : row.is_active ? 'Active' : 'Inactive',
            badge: true,
          },
        ],
        fields: [
          { name: 'name', label: 'Display Name', type: 'text', required: true },
          { name: 'email', label: 'Login Email', type: 'email', required: true },
          {
            name: 'password',
            label: 'Password (min 8 chars; leave blank on edit to keep current)',
            type: 'password',
            requiredOnCreate: true,
          },
          {
            name: 'role',
            label: 'Role',
            type: 'select',
            required: true,
            default: 'service_advisor',
            options: USER_ROLES,
          },
          {
            name: 'employee_id',
            label: 'Link to Employee (optional)',
            type: 'select',
            optionEndpoint: '/employees',
            optionLabel: (item) => `${item.full_name} (${item.position})`,
          },
          { name: 'is_active', label: 'Active account', type: 'checkbox', default: true },
        ],
      },
    ],
  },
  customers: {
    desc: 'Maintain customer profiles and registered vehicles.',
    tabs: [
      {
        key: 'customers',
        label: 'Customers',
        endpoint: '/customers',
        createLabel: 'Add customer',
        createRoles: ['admin', 'manager', 'service_advisor', 'staff'],
        editRoles: ['admin', 'manager', 'service_advisor', 'staff'],
        deleteRoles: ['admin', 'manager'],
        supportsServiceHistory: true,
        columns: [
          { key: 'full_name', label: 'Customer', subKey: 'email' },
          { key: 'phone', label: 'Phone' },
          { key: 'address', label: 'Address' },
          { key: 'vehicles_count', label: 'Vehicles' },
          { key: 'repair_orders_count', label: 'Service Visits' },
        ],
        fields: [
          { name: 'full_name', label: 'Full Name', type: 'text', required: true },
          { name: 'phone', label: 'Phone', type: 'text' },
          { name: 'email', label: 'Email', type: 'email' },
          { name: 'address', label: 'Address', type: 'textarea' },
        ],
      },
      {
        key: 'vehicles',
        label: 'Vehicles',
        endpoint: '/vehicles',
        createLabel: 'Add vehicle',
        createRoles: ['admin', 'manager', 'service_advisor', 'staff'],
        editRoles: ['admin', 'manager', 'service_advisor', 'staff'],
        deleteRoles: ['admin', 'manager'],
        supportsVehicleHistory: true,
        columns: [
          { key: 'plate_no', label: 'Plate Number', subKey: 'vin' },
          {
            key: 'make',
            label: 'Vehicle',
            render: (row) => `${row.make} ${row.model} ${row.year || ''}`.trim(),
          },
          { key: 'customer.full_name', label: 'Owner' },
          { key: 'mileage', label: 'Mileage (km)' },
        ],
        fields: [
          {
            name: 'customer_id',
            label: 'Owner',
            type: 'select',
            required: true,
            optionEndpoint: '/customers',
            optionLabel: (item) => item.full_name,
          },
          { name: 'plate_no', label: 'Plate Number', type: 'text', required: true },
          { name: 'vin', label: 'VIN', type: 'text' },
          {
            name: 'make',
            label: 'Make',
            type: 'select-or-custom',
            required: true,
            options: vehicleMakes.filter((m) => m !== 'Other').map((m) => ({ value: m, label: m })),
          },
          {
            name: 'model',
            label: 'Model',
            type: 'vehicle-model',
            dependsOn: 'make',
            modelMap: vehicleModelsByMake,
            required: true,
          },
          { name: 'year', label: 'Year', type: 'number' },
          { name: 'mileage', label: 'Mileage', type: 'number', default: 0 },
        ],
      },
    ],
  },
  repairs: {
    desc: 'Manage appointments, diagnostics, mechanic assignments, line items, and service catalog.',
    tabs: [
      {
        key: 'repair-orders',
        label: 'Repair Orders',
        endpoint: '/repair-orders',
        createLabel: 'New repair order',
        createRoles: ['admin', 'manager', 'service_advisor', 'staff'],
        editRoles: ['admin', 'manager', 'service_advisor', 'mechanic', 'staff'],
        statusRoles: ['admin', 'manager', 'service_advisor', 'mechanic', 'staff'],
        deleteRoles: ['admin', 'manager'],
        supportsStatusUpdate: true,
        supportsConfirmEmail: true,
        canConfirmRoles: ['admin', 'manager', 'service_advisor', 'staff'],
        supportsLineItems: true,
        supportsMineFilter: true,
        statusFilters: ['All', 'Pending', 'Confirmed', 'In Progress', 'Ready for Pickup', 'Completed'],
        columns: [
          {
            key: 'id',
            label: 'Order',
            render: (row) => `RO-${String(row.id).padStart(4, '0')}`,
            subRender: (row) =>
              [row.customer?.full_name, row.customer?.email || row.customer?.phone]
                .filter(Boolean)
                .join(' · ') || '—',
          },
          {
            key: 'vehicle',
            label: 'Vehicle',
            render: (row) =>
              row.vehicle ? `${row.vehicle.make} ${row.vehicle.model}` : '—',
            subRender: (row) => row.vehicle?.plate_no || '',
          },
          {
            key: 'services',
            label: 'Services',
            render: (row) =>
              Array.isArray(row.services) && row.services.length
                ? row.services.map((s) => s.name).join(', ')
                : 'No services',
            subRender: (row) =>
              row.mechanic?.full_name
                ? `Mech: ${row.mechanic.full_name}`
                : row.notes
                  ? `Note: ${row.notes}`
                  : '',
          },
          {
            key: 'appointment_at',
            label: 'Visit Type / Time',
            render: (row) =>
              row.source === 'Walk-in' ? 'WALK-IN' : `BOOKING · ${row.appointment_at ? String(row.appointment_at).replace('T', ' ').slice(0, 16) : '—'}`,
            subRender: (row) =>
              row.email_status ? `Email: ${row.email_status}` : '',
          },
          {
            key: 'labor_total',
            label: 'Total',
            render: (row) =>
              formatCurrency(Number(row.labor_total || 0) + Number(row.parts_total || 0)),
            subRender: (row) => {
              const paid = Number(row.invoice?.net_paid || 0)
              if (!paid) return ''
              const bal = Number(row.invoice?.balance_due ?? 0)
              return bal > 0
                ? `Paid ${formatCurrency(paid)} · Bal ${formatCurrency(bal)}`
                : `Paid ${formatCurrency(paid)} (Full)`
            },
          },
          {
            key: 'status',
            label: 'Status',
            badge: true,
            render: (row) => formatInvoiceStatus(row.status),
          },
        ],
        fields: [
          {
            name: 'customer_id',
            label: 'Customer',
            type: 'select',
            required: true,
            roles: ['admin', 'manager', 'service_advisor', 'staff'],
            optionEndpoint: '/customers',
            optionLabel: (item) => item.full_name,
          },
          {
            name: 'vehicle_id',
            label: 'Vehicle',
            type: 'select',
            required: true,
            roles: ['admin', 'manager', 'service_advisor', 'staff'],
            optionEndpoint: '/vehicles',
            dependsOn: 'customer_id',
            optionLabel: (item) =>
              `${item.plate_no} — ${item.make} ${item.model} (${item.customer?.full_name || ''})`,
          },
          {
            name: 'mechanic_id',
            label: 'Assigned Mechanic',
            type: 'select',
            optionEndpoint: '/employees/mechanics',
            optionDisabled: (item, currentVal) =>
              item.available === false && String(item.id) !== String(currentVal ?? ''),
            optionLabel: (item) =>
              `${item.full_name} — ${item.position} (${item.availability_label || (item.available ? 'Available' : 'Not Available')})`,
            roles: ['admin', 'manager', 'service_advisor', 'staff'],
          },
          {
            name: 'status',
            label: 'Status',
            type: 'select',
            required: true,
            default: 'Pending',
            options: REPAIR_STATUSES.map((s) => ({ value: s, label: s })),
          },
          {
            name: 'priority',
            label: 'Priority',
            type: 'select',
            default: 'Normal',
            roles: ['admin', 'manager', 'service_advisor', 'staff'],
            options: [
              { value: 'Low', label: 'Low' },
              { value: 'Normal', label: 'Normal' },
              { value: 'High', label: 'High' },
              { value: 'Urgent', label: 'Urgent' },
            ],
          },
          { name: 'diagnosis', label: 'Diagnosis & Inspection Results', type: 'textarea' },
          { name: 'notes', label: 'Repair Notes & Reported Issues', type: 'textarea' },
        ],
      },
      {
        key: 'appointments',
        label: 'Customer Appointments',
        endpoint: '/repair-orders?appointments_only=1',
        allowedRoles: ['admin', 'manager', 'service_advisor', 'staff'],
        createLabel: 'New repair order',
        createRoles: ['admin', 'manager', 'service_advisor', 'staff'],
        editRoles: ['admin', 'manager', 'service_advisor', 'mechanic', 'staff'],
        statusRoles: ['admin', 'manager', 'service_advisor', 'mechanic', 'staff'],
        deleteRoles: ['admin', 'manager'],
        supportsStatusUpdate: true,
        supportsConfirmEmail: true,
        canConfirmRoles: ['admin', 'manager', 'service_advisor', 'staff'],
        supportsLineItems: true,
        supportsMineFilter: true,
        statusFilters: ['All', 'Pending', 'Confirmed', 'In Progress', 'Ready for Pickup', 'Completed'],
        columns: [
          {
            key: 'id',
            label: 'Order',
            render: (row) => `RO-${String(row.id).padStart(4, '0')}`,
            subRender: (row) =>
              [row.customer?.full_name, row.customer?.email || row.customer?.phone]
                .filter(Boolean)
                .join(' · ') || '—',
          },
          {
            key: 'vehicle',
            label: 'Vehicle',
            render: (row) =>
              row.vehicle ? `${row.vehicle.make} ${row.vehicle.model}` : '—',
            subRender: (row) => row.vehicle?.plate_no || '',
          },
          {
            key: 'services',
            label: 'Services',
            render: (row) =>
              Array.isArray(row.services) && row.services.length
                ? row.services.map((s) => s.name).join(', ')
                : 'No services',
            subRender: (row) =>
              row.mechanic?.full_name
                ? `Mech: ${row.mechanic.full_name}`
                : row.notes
                  ? `Note: ${row.notes}`
                  : '',
          },
          {
            key: 'appointment_at',
            label: 'Schedule',
            render: (row) =>
              row.appointment_at ? String(row.appointment_at).replace('T', ' ').slice(0, 16) : 'Walk-in',
            subRender: (row) =>
              row.email_status ? `Email: ${row.email_status}` : 'Email not sent',
          },
          {
            key: 'labor_total',
            label: 'Estimate',
            render: (row) =>
              formatCurrency(Number(row.labor_total || 0) + Number(row.parts_total || 0)),
            subRender: (row) => {
              const paid = Number(row.invoice?.net_paid || 0)
              if (!paid) return 'Unpaid'
              const bal = Number(row.invoice?.balance_due ?? 0)
              return bal > 0
                ? `Downpayment: ${formatCurrency(paid)} · Bal: ${formatCurrency(bal)}`
                : `Paid in Full (${formatCurrency(paid)})`
            },
          },
          {
            key: 'status',
            label: 'Status',
            badge: true,
            render: (row) => formatInvoiceStatus(row.status),
          },
        ],
        fields: [
          {
            name: 'customer_id',
            label: 'Customer',
            type: 'select',
            required: true,
            optionEndpoint: '/customers',
            optionLabel: (item) => item.full_name,
          },
          {
            name: 'vehicle_id',
            label: 'Vehicle',
            type: 'select',
            required: true,
            optionEndpoint: '/vehicles',
            dependsOn: 'customer_id',
            optionLabel: (item) =>
              `${item.plate_no} — ${item.make} ${item.model} (${item.customer?.full_name || ''})`,
          },
          {
            name: 'mechanic_id',
            label: 'Assigned Mechanic',
            type: 'select',
            optionEndpoint: '/employees/mechanics',
            optionDisabled: (item, currentVal) =>
              item.available === false && String(item.id) !== String(currentVal ?? ''),
            optionLabel: (item) =>
              `${item.full_name} — ${item.position} (${item.availability_label || (item.available ? 'Available' : 'Not Available')})`,
          },
          {
            name: 'status',
            label: 'Status',
            type: 'select',
            required: true,
            createOnly: true,
            default: 'Pending',
            options: REPAIR_STATUSES.map((s) => ({ value: s, label: s })),
          },
          { name: 'diagnosis', label: 'Diagnosis', type: 'textarea' },
          { name: 'notes', label: 'Notes', type: 'textarea' },
        ],
      },
      {
        key: 'services',
        label: 'Service Catalog',
        endpoint: '/services',
        allowedRoles: ['admin', 'manager', 'service_advisor', 'staff'],
        createLabel: 'Add service',
        createRoles: ['admin', 'manager'],
        editRoles: ['admin', 'manager'],
        deleteRoles: ['admin', 'manager'],
        columns: [
          { key: 'name', label: 'Service Name', subKey: 'description' },
          { key: 'labor_hours', label: 'Labor Hours' },
          { key: 'base_price', label: 'Base Price', format: formatCurrency },
          {
            key: 'is_active',
            label: 'State',
            render: (row) => (row.is_active ? 'Active' : 'Inactive'),
            badge: true,
          },
        ],
        fields: [
          { name: 'name', label: 'Service Name', type: 'text', required: true },
          { name: 'labor_hours', label: 'Labor Hours', type: 'number', required: true, step: '0.25', default: 1 },
          { name: 'base_price', label: 'Base Price', type: 'number', required: true, step: '0.01', default: 0 },
          { name: 'description', label: 'Description', type: 'textarea' },
          { name: 'is_active', label: 'Active in catalog', type: 'checkbox', default: true },
        ],
      },
      {
        key: 'appointment-waitlist',
        label: 'Appointment Waitlist',
        endpoint: '/appointment-waitlist',
        allowedRoles: ['admin', 'manager', 'service_advisor', 'staff'],
        createLabel: 'Add to waitlist',
        createRoles: ['admin', 'manager', 'service_advisor', 'staff'],
        editRoles: ['admin', 'manager', 'service_advisor', 'staff'],
        statusFilters: ['All', 'Waiting', 'Contacted', 'Booked', 'Removed'],
        columns: [
          { key: 'customer.full_name', label: 'Customer', subKey: 'customer.email' },
          { key: 'vehicle.plate_no', label: 'Vehicle', subKey: 'vehicle.make' },
          { key: 'service.name', label: 'Requested Service' },
          { key: 'preferred_date', label: 'Preferred Date', format: formatDate },
          { key: 'time_slot', label: 'Time Slot' },
          { key: 'status', label: 'Status', badge: true },
        ],
        fields: [
          { name: 'customer_id', label: 'Customer', type: 'select', required: true, optionEndpoint: '/customers', optionLabel: (item) => item.full_name },
          { name: 'vehicle_id', label: 'Vehicle', type: 'select', required: true, dependsOn: 'customer_id', optionEndpoint: '/vehicles', optionLabel: (item) => `${item.plate_no} — ${item.make} ${item.model}` },
          { name: 'service_id', label: 'Requested Service', type: 'select', optionEndpoint: '/services', optionLabel: (item) => item.name },
          { name: 'preferred_date', label: 'Preferred Date', type: 'date', required: true },
          { name: 'time_slot', label: 'Preferred Time', type: 'text' },
          { name: 'status', label: 'Status', type: 'select', required: true, default: 'Waiting', options: ['Waiting', 'Contacted', 'Booked', 'Removed'].map((value) => ({ value, label: value })) },
          { name: 'note', label: 'Notes', type: 'textarea' },
        ],
      },
      {
        key: 'parts-requests',
        label: 'Parts Requests',
        endpoint: '/parts-requests',
        allowedRoles: ['admin', 'manager', 'service_advisor', 'staff'],
        createLabel: 'Request spare part',
        createRoles: ['admin', 'manager', 'service_advisor', 'staff'],
        editRoles: ['admin', 'manager', 'service_advisor', 'staff'],
        statusFilters: ['All', 'Pending', 'Approved', 'Rejected'],
        columns: [
          { key: 'repair_order_id', label: 'Repair Order', render: (row) => `RO-${String(row.repair_order_id).padStart(4, '0')}` },
          { key: 'part.name', label: 'Part', subKey: 'part.sku' },
          { key: 'quantity', label: 'Quantity' },
          { key: 'requester.name', label: 'Requested By' },
          { key: 'status', label: 'Status', badge: true },
        ],
        fields: [
          { name: 'repair_order_id', label: 'Repair Order', type: 'select', required: true, optionEndpoint: '/repair-orders', optionLabel: (item) => `RO-${String(item.id).padStart(4, '0')} · ${item.vehicle?.plate_no || ''}` },
          { name: 'part_id', label: 'Part', type: 'select', required: true, optionEndpoint: '/parts', optionLabel: (item) => `${item.name} (${item.sku})` },
          { name: 'quantity', label: 'Quantity', type: 'number', required: true, min: 1, default: 1 },
          { name: 'status', label: 'Decision', type: 'select', required: true, default: 'Pending', options: ['Pending', 'Approved', 'Rejected'].map((value) => ({ value, label: value })) },
          { name: 'note', label: 'Note', type: 'textarea' },
        ],
      },
    ],
  },
  inventory: {
    desc: 'Monitor spare parts, stock levels, reorder thresholds, and suppliers.',
    tabs: [
      {
        key: 'parts',
        label: 'Spare Parts',
        endpoint: '/parts',
        createLabel: 'Add spare part',
        createRoles: ['admin', 'manager', 'service_advisor', 'staff'],
        editRoles: ['admin', 'manager', 'service_advisor', 'staff'],
        stockRoles: ['admin', 'manager', 'service_advisor', 'staff'],
        deleteRoles: ['admin', 'manager'],
        allowedRoles: ['admin', 'manager', 'service_advisor', 'cashier', 'staff', 'mechanic'],
        requiresPermission: 'can_view_inventory',
        supportsStockAdjust: true,
        columns: [
          { key: 'name', label: 'Part', subKey: 'sku' },
          { key: 'supplier.name', label: 'Supplier' },
          { key: 'stock_qty', label: 'Stock' },
          { key: 'reorder_level', label: 'Reorder At' },
          { key: 'unit_price', label: 'Unit Price', format: formatCurrency },
        ],
        fields: [
          {
            name: 'supplier_id',
            label: 'Supplier',
            type: 'select',
            optionEndpoint: '/suppliers',
            optionLabel: (item) => item.name,
          },
          { name: 'sku', label: 'Part Code', type: 'text', required: true },
          { name: 'name', label: 'Part Name', type: 'text', required: true },
          { name: 'stock_qty', label: 'Starting Stock', type: 'number', required: true, createOnly: true, default: 0 },
          { name: 'reorder_level', label: 'Reorder Level', type: 'number', required: true, default: 5 },
          { name: 'unit_cost', label: 'Unit Cost', type: 'number', required: true, step: '0.01', default: 0 },
          { name: 'unit_price', label: 'Unit Price', type: 'number', required: true, step: '0.01', default: 0 },
        ],
      },
      {
        key: 'suppliers',
        label: 'Suppliers',
        endpoint: '/suppliers',
        allowedRoles: ['admin', 'manager', 'service_advisor', 'staff'],
        createLabel: 'Add supplier',
        createRoles: ['admin', 'manager', 'service_advisor', 'staff'],
        editRoles: ['admin', 'manager', 'service_advisor', 'staff'],
        deleteRoles: ['admin', 'manager'],
        requiresPermission: 'can_manage_inventory',
        columns: [
          { key: 'name', label: 'Supplier', subKey: 'email' },
          { key: 'contact_no', label: 'Contact Number' },
          { key: 'address', label: 'Address' },
          { key: 'parts_count', label: 'Parts Linked' },
        ],
        fields: [
          { name: 'name', label: 'Supplier Name', type: 'text', required: true },
          { name: 'contact_no', label: 'Contact Number', type: 'text' },
          { name: 'email', label: 'Email', type: 'email' },
          { name: 'address', label: 'Address', type: 'textarea' },
        ],
      },
    ],
  },
  sales: {
    desc: 'Create invoices, print receipts, record payments, and handle refunds or reversals.',
    tabs: [
      {
        key: 'invoices',
        label: 'Invoices',
        endpoint: '/invoices',
        createLabel: 'Create invoice',
        createRoles: ['admin', 'manager', 'cashier', 'service_advisor', 'staff'],
        editRoles: ['admin', 'manager', 'cashier', 'service_advisor', 'staff'],
        deleteRoles: ['admin', 'manager'],
        supportsReceipt: true,
        supportsQuickPay: true,
        quickPayRoles: ['admin', 'manager', 'cashier', 'service_advisor', 'staff'],
        statusFilters: ['All', 'Unpaid', 'Partial', 'Paid', 'Void'],
        searchPlaceholder: 'Search customer, plate, INV-0001...',
        columns: [
          {
            key: 'id',
            label: 'Invoice',
            render: (row) => `INV-${String(row.id).padStart(4, '0')}`,
            subRender: (row) => row.repair_order?.customer?.full_name || '—',
          },
          {
            key: 'repair_order_id',
            label: 'Job & Vehicle',
            render: (row) => {
              const roCode = `RO-${String(row.repair_order_id).padStart(4, '0')}`
              const v = row.repair_order?.vehicle
              return v ? `${roCode} · ${v.make} ${v.model}` : roCode
            },
            subRender: (row) => row.repair_order?.vehicle?.plate_no || '',
          },
          { key: 'issued_at', label: 'Issued Date', format: formatDate },
          { key: 'subtotal', label: 'Subtotal', format: formatCurrency },
          { key: 'tax', label: 'Tax', format: formatCurrency },
          {
            key: 'total',
            label: 'Total',
            format: formatCurrency,
            subRender: (row) =>
              row.status === 'Void'
                ? 'Voided'
                : `Balance: ${formatCurrency(row.balance_due ?? row.total)}`,
          },
          {
            key: 'status',
            label: 'Status',
            badge: true,
            render: (row) => formatInvoiceStatus(row.status),
          },
        ],
        fields: [
          {
            name: 'repair_order_id',
            label: 'Repair Order',
            type: 'select',
            required: true,
            createOnly: true,
            optionEndpoint: '/repair-orders',
            optionFilter: (item) => !item.invoice && item.status !== 'Cancelled',
            optionLabel: (item) =>
              `RO-${String(item.id).padStart(4, '0')} · ${item.customer?.full_name || ''} (${item.status})`,
          },
          {
            name: 'issued_at',
            label: 'Issued Date',
            type: 'date',
            required: true,
            createOnly: true,
            default: new Date().toISOString().slice(0, 10),
          },
          {
            name: 'subtotal',
            label: 'Subtotal (Auto-calculated)',
            type: 'number',
            step: '0.01',
            readonly: true,
            createOnly: true,
          },
          {
            name: 'tax',
            label: 'Tax (Auto-calculated)',
            type: 'number',
            required: true,
            step: '0.01',
            default: 0,
            readonly: true,
            createOnly: true,
          },
          {
            name: 'status',
            label: 'Status',
            type: 'select',
            required: true,
            default: 'Unpaid',
            createOptions: [{ value: 'Unpaid', label: 'Unpaid (use Pay Now after saving to collect payment)' }],
            options: INVOICE_STATUSES.map((s) => ({ value: s, label: formatInvoiceStatus(s) })),
          },
        ],
      },
      {
        key: 'payments',
        label: 'Payments',
        endpoint: '/payments',
        createLabel: 'Record payment',
        createRoles: ['admin', 'manager', 'cashier', 'service_advisor', 'staff'],
        reverseRoles: ['admin', 'manager', 'cashier'],
        immutableRecords: true,
        supportsReversal: true,
        supportsReceipt: true,
        receiptField: 'invoice_id',
        statusFilters: ['All', 'Recorded', 'Reversed'],
        searchPlaceholder: 'Search customer, plate, PAY-0001...',
        columns: [
          {
            key: 'id',
            label: 'Payment',
            render: (row) => `PAY-${String(row.id).padStart(4, '0')}`,
            subRender: (row) => row.invoice?.repair_order?.customer?.full_name || '—',
          },
          {
            key: 'invoice_id',
            label: 'Invoice',
            render: (row) => `INV-${String(row.invoice_id).padStart(4, '0')}`,
          },
          { key: 'paid_at', label: 'Paid Date', format: formatDate },
          { key: 'method', label: 'Method', subKey: 'reference_no' },
          { key: 'amount', label: 'Amount', format: formatCurrency },
          {
            key: 'reversal',
            label: 'Payment Status',
            render: (row) => (row.reversal ? 'Reversed' : 'Recorded'),
            badge: true,
          },
          {
            key: 'receipt_email_status',
            label: 'Receipt Email',
            render: (row) => row.receipt_email_status || 'Not sent',
            badge: true,
          },
        ],
        fields: [
          {
            name: 'invoice_id',
            label: 'Invoice',
            type: 'select',
            required: true,
            optionEndpoint: '/invoices',
            optionFilter: (item) =>
              !['Paid', 'Void'].includes(item.status) && Number(item.balance_due ?? item.total) > 0,
            optionLabel: (item) => {
              const balance = item.balance_due ?? Math.max(0, Number(item.total || 0))
              return `INV-${String(item.id).padStart(4, '0')} · ${item.repair_order?.customer?.full_name || ''} (Total ${formatCurrency(item.total)} · Balance ${formatCurrency(balance)} · ${formatInvoiceStatus(item.status)})`
            },
          },
          {
            name: 'paid_at',
            label: 'Payment Date',
            type: 'date',
            required: true,
            default: new Date().toISOString().slice(0, 10),
          },
          { name: 'amount', label: 'Amount', type: 'number', required: true, step: '0.01' },
          {
            name: 'method',
            label: 'Method',
            type: 'select',
            required: true,
            default: 'Cash',
            options: PAYMENT_METHODS.map((m) => ({ value: m, label: m })),
          },
          { name: 'reference_no', label: 'Reference Number', type: 'text' },
        ],
      },
    ],
  },
}
