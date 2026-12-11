<?php

/*
|--------------------------------------------------------------------------
| KhataFlow application settings
|--------------------------------------------------------------------------
|
| Permissions are defined here because each one maps to a feature in the
| code. Roles are NOT defined here: every company creates and edits its own
| roles from the Roles screen. The "default_roles" below are only the
| starting set a new company receives, and they can be edited afterwards.
|
| After adding a permission, run: php artisan khataflow:sync-permissions
|
*/

return [

    // The role every company owner gets. It always has every permission and cannot be edited or deleted.
    'admin_role' => 'Admin',

    'permissions' => [
        'Dashboard' => [
            'dashboard.view' => 'View dashboard',
        ],
        'Company' => [
            'company.manage' => 'Edit company settings',
        ],
        'Users' => [
            'users.view' => 'View users',
            'users.manage' => 'Add, edit and remove users',
        ],
        'Roles' => [
            'roles.view' => 'View roles',
            'roles.manage' => 'Create, edit and delete roles',
        ],
        'Customers' => [
            'customers.view' => 'View customers',
            'customers.create' => 'Create customers',
            'customers.edit' => 'Edit customers',
            'customers.delete' => 'Delete customers',
        ],
        'Vendors' => [
            'vendors.view' => 'View vendors',
            'vendors.create' => 'Create vendors',
            'vendors.edit' => 'Edit vendors',
            'vendors.delete' => 'Delete vendors',
        ],
        'Items' => [
            'items.view' => 'View items',
            'items.create' => 'Create items',
            'items.edit' => 'Edit items',
            'items.delete' => 'Delete items',
        ],
        'Invoices' => [
            'invoices.view' => 'View invoices',
            'invoices.create' => 'Create invoices',
            'invoices.edit' => 'Edit invoices',
            'invoices.delete' => 'Delete invoices',
            'invoices.send' => 'Email invoices to customers',
        ],
        'Payments' => [
            'payments.view' => 'View payments',
            'payments.create' => 'Record payments',
            'payments.delete' => 'Delete payments',
        ],
        'Reports' => [
            'reports.view' => 'View reports',
        ],
    ],

    'default_roles' => [
        'Accountant' => [
            'dashboard.view',
            'users.view', 'roles.view',
            'customers.view', 'customers.create', 'customers.edit', 'customers.delete',
            'vendors.view', 'vendors.create', 'vendors.edit', 'vendors.delete',
            'items.view', 'items.create', 'items.edit', 'items.delete',
            'invoices.view', 'invoices.create', 'invoices.edit', 'invoices.delete', 'invoices.send',
            'payments.view', 'payments.create', 'payments.delete',
            'reports.view',
        ],
        'Staff' => [
            'dashboard.view',
            'customers.view', 'customers.create',
            'items.view',
            'invoices.view', 'invoices.create',
            'payments.view',
        ],
    ],

    'currencies' => [
        'INR' => 'Indian Rupee (₹)',
    ],

    'logo_max_kb' => 1024,

];
