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
        'Audit log' => [
            'audit.view' => 'View the audit log of all changes',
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
        'Estimates' => [
            'estimates.view' => 'View estimates',
            'estimates.create' => 'Create estimates',
            'estimates.edit' => 'Edit estimates and convert them to invoices',
            'estimates.delete' => 'Delete estimates',
        ],
        'Credit notes' => [
            'credit_notes.view' => 'View credit notes',
            'credit_notes.create' => 'Create credit notes',
            'credit_notes.delete' => 'Delete credit notes',
        ],
        'Bills' => [
            'bills.view' => 'View vendor bills',
            'bills.create' => 'Record vendor bills',
            'bills.edit' => 'Edit and void vendor bills',
            'bills.delete' => 'Delete vendor bills',
        ],
        'Payments made' => [
            'vendor_payments.view' => 'View payments made',
            'vendor_payments.create' => 'Record payments to vendors',
            'vendor_payments.delete' => 'Delete payments made',
        ],
        'Expenses' => [
            'expenses.view' => 'View expenses',
            'expenses.create' => 'Record expenses',
            'expenses.edit' => 'Edit expenses',
            'expenses.delete' => 'Delete expenses',
        ],
        'Accounting' => [
            'accounts.view' => 'View chart of accounts',
            'accounts.manage' => 'Add, edit and delete accounts',
            'journals.view' => 'View manual journals',
            'journals.create' => 'Record manual journals',
            'journals.delete' => 'Delete manual journals',
        ],
        'Banking' => [
            'banking.view' => 'View bank accounts and statements',
            'banking.reconcile' => 'Import statements and reconcile',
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
            'estimates.view', 'estimates.create', 'estimates.edit', 'estimates.delete',
            'credit_notes.view', 'credit_notes.create', 'credit_notes.delete',
            'bills.view', 'bills.create', 'bills.edit', 'bills.delete',
            'vendor_payments.view', 'vendor_payments.create', 'vendor_payments.delete',
            'expenses.view', 'expenses.create', 'expenses.edit', 'expenses.delete',
            'accounts.view', 'accounts.manage', 'journals.view', 'journals.create', 'journals.delete',
            'banking.view', 'banking.reconcile',
            'reports.view',
        ],
        'Staff' => [
            'dashboard.view',
            'customers.view', 'customers.create',
            'items.view',
            'invoices.view', 'invoices.create',
            'payments.view',
            'estimates.view', 'estimates.create',
            'expenses.view', 'expenses.create',
        ],
    ],

    // Payment terms a new company starts with. Each company can add, rename or delete them.
    'default_payment_terms' => [
        'Due on receipt' => 0,
        'Net 15' => 15,
        'Net 30' => 30,
        'Net 45' => 45,
        'Net 60' => 60,
    ],
    'default_payment_term' => 'Net 30',

    // Payment reminders a new company starts with. They are off until the company turns them on.
    // days: negative = before the due date, positive = after it.
    'default_reminder_rules' => [
        -3 => ['Invoice {invoice_number} is due on {due_date}', "Dear {customer_name},\n\nThis is a friendly reminder that invoice {invoice_number} for {amount_due} is due on {due_date}.\n\nPlease ignore this message if you have already paid.\n\nRegards,\n{company_name}"],
        1 => ['Payment overdue: invoice {invoice_number}', "Dear {customer_name},\n\nInvoice {invoice_number} for {amount_due} was due on {due_date} and is now overdue.\n\nPlease arrange the payment at the earliest. If you have already paid, please share the payment details so we can update our records.\n\nRegards,\n{company_name}"],
        7 => ['Second reminder: invoice {invoice_number} is {days_overdue} days overdue', "Dear {customer_name},\n\nOur records show that invoice {invoice_number} for {amount_due}, due on {due_date}, is still unpaid ({days_overdue} days overdue).\n\nPlease make the payment or let us know if there is any issue with the invoice.\n\nRegards,\n{company_name}"],
        15 => ['Final reminder: invoice {invoice_number}', "Dear {customer_name},\n\nInvoice {invoice_number} for {amount_due} is now {days_overdue} days overdue. Please settle it immediately.\n\nRegards,\n{company_name}"],
    ],

    /*
    | GST treatment of a customer or vendor. These are legal categories under GST, so they
    | live in code. "gstin" says whether a GSTIN is required; "place_of_supply" whether
    | an Indian state must be chosen (not for overseas parties).
    */
    'gst_treatments' => [
        'registered' => ['label' => 'Registered business (regular)', 'gstin' => true, 'place_of_supply' => true],
        'composition' => ['label' => 'Registered business (composition)', 'gstin' => true, 'place_of_supply' => true],
        'unregistered' => ['label' => 'Unregistered business', 'gstin' => false, 'place_of_supply' => true],
        'consumer' => ['label' => 'Consumer', 'gstin' => false, 'place_of_supply' => true],
        'sez' => ['label' => 'Special Economic Zone (SEZ)', 'gstin' => true, 'place_of_supply' => true],
        'overseas' => ['label' => 'Overseas', 'gstin' => false, 'place_of_supply' => false],
    ],

    /*
    | Tax rates a new company starts with (GST slabs after the September 2025 rate
    | rationalisation). Each company can add, edit or delete them from Organization → Taxes.
    */
    'default_tax_rates' => [
        'GST 0.25%' => 0.25,
        'GST 3%' => 3,
        'GST 5%' => 5,
        'GST 18%' => 18,
        'GST 40%' => 40,
    ],
    'default_tax_rate' => 'GST 18%',

    // Legal GST categories of an item, so they live in code. Only "taxable" items carry a tax rate.
    'tax_preferences' => [
        'taxable' => 'Taxable',
        'exempt' => 'Exempt',
        'nil_rated' => 'Nil rated',
        'non_gst' => 'Non-GST supply',
    ],

    'item_types' => [
        'goods' => 'Goods',
        'service' => 'Service',
    ],

    // Unit Quantity Codes accepted by the GST portal (used in GSTR-1 and e-invoices).
    'uqc' => [
        'BAG' => 'Bags', 'BAL' => 'Bale', 'BDL' => 'Bundles', 'BKL' => 'Buckles', 'BOU' => 'Billions of units',
        'BOX' => 'Box', 'BTL' => 'Bottles', 'BUN' => 'Bunches', 'CAN' => 'Cans', 'CBM' => 'Cubic meters',
        'CCM' => 'Cubic centimeters', 'CMS' => 'Centimeters', 'CTN' => 'Cartons', 'DOZ' => 'Dozens', 'DRM' => 'Drums',
        'GGK' => 'Great gross', 'GMS' => 'Grams', 'GRS' => 'Gross', 'GYD' => 'Gross yards', 'KGS' => 'Kilograms',
        'KLR' => 'Kilolitre', 'KME' => 'Kilometre', 'LTR' => 'Litre', 'MLT' => 'Millilitre', 'MTR' => 'Meters',
        'MTS' => 'Metric ton', 'NOS' => 'Numbers', 'OTH' => 'Others', 'PAC' => 'Packs', 'PCS' => 'Pieces',
        'PRS' => 'Pairs', 'QTL' => 'Quintal', 'ROL' => 'Rolls', 'SET' => 'Sets', 'SQF' => 'Square feet',
        'SQM' => 'Square meters', 'SQY' => 'Square yards', 'TBS' => 'Tablets', 'TGM' => 'Ten gross',
        'THD' => 'Thousands', 'TON' => 'Tonnes', 'TUB' => 'Tubes', 'UGS' => 'US gallons', 'UNT' => 'Units',
        'YDS' => 'Yards',
    ],

    // Units a new company starts with: name => UQC. Each company can add, rename or delete them.
    'default_units' => [
        'Nos' => 'NOS',
        'Pcs' => 'PCS',
        'Box' => 'BOX',
        'Kg' => 'KGS',
        'Gram' => 'GMS',
        'Litre' => 'LTR',
        'Metre' => 'MTR',
        'Set' => 'SET',
        'Hour' => 'OTH',
    ],

    /*
    | Document numbering a new company starts with. Prefix, padding and the yearly reset
    | are editable under Organization → Invoice settings. With "reset_yearly" the number
    | includes the financial year and restarts at 1 each year: INV-2026-27/0001.
    */
    'document_series' => [
        'invoice' => ['prefix' => 'INV-', 'padding' => 4, 'reset_yearly' => true],
        'payment' => ['prefix' => 'PAY-', 'padding' => 4, 'reset_yearly' => true],
        'estimate' => ['prefix' => 'EST-', 'padding' => 4, 'reset_yearly' => true],
        'credit_note' => ['prefix' => 'CN-', 'padding' => 4, 'reset_yearly' => true],
        'vendor_payment' => ['prefix' => 'PM-', 'padding' => 4, 'reset_yearly' => true],
        'journal' => ['prefix' => 'JV-', 'padding' => 4, 'reset_yearly' => true],
    ],

    // How customers pay. Each company can add, rename or delete them.
    /*
    | Chart of accounts. Every account has a type (which statement it belongs to and its normal
    | balance) and a sub-type (the section it is shown under).
    */
    'account_types' => [
        'asset' => ['label' => 'Assets', 'normal' => 'debit', 'sub_types' => [
            'cash' => 'Cash',
            'bank' => 'Bank',
            'receivable' => 'Accounts receivable',
            'current_asset' => 'Other current asset',
            'fixed_asset' => 'Fixed asset',
        ]],
        'liability' => ['label' => 'Liabilities', 'normal' => 'credit', 'sub_types' => [
            'payable' => 'Accounts payable',
            'current_liability' => 'Other current liability',
            'long_term_liability' => 'Long-term liability',
        ]],
        'equity' => ['label' => 'Equity', 'normal' => 'credit', 'sub_types' => [
            'equity' => 'Equity',
        ]],
        'income' => ['label' => 'Income', 'normal' => 'credit', 'sub_types' => [
            'income' => 'Income',
            'other_income' => 'Other income',
        ]],
        'expense' => ['label' => 'Expenses', 'normal' => 'debit', 'sub_types' => [
            'cost_of_sales' => 'Cost of goods sold',
            'expense' => 'Expense',
            'other_expense' => 'Other expense',
        ]],
    ],

    // Accounts a new company starts with: [code, name, type, sub-type, system key].
    // System accounts are used by automatic postings; they can be renamed but not deleted.
    // Expense categories get their own expense accounts (60xx) when they are created.
    'default_accounts' => [
        ['1000', 'Cash in hand', 'asset', 'cash', 'cash'],
        ['1010', 'Bank account', 'asset', 'bank', 'bank'],
        ['1100', 'Accounts receivable', 'asset', 'receivable', 'receivable'],
        ['1200', 'Input CGST', 'asset', 'current_asset', 'input_cgst'],
        ['1201', 'Input SGST', 'asset', 'current_asset', 'input_sgst'],
        ['1202', 'Input IGST', 'asset', 'current_asset', 'input_igst'],
        ['1500', 'Furniture and equipment', 'asset', 'fixed_asset', null],
        ['2000', 'Accounts payable', 'liability', 'payable', 'payable'],
        ['2100', 'Output CGST', 'liability', 'current_liability', 'output_cgst'],
        ['2101', 'Output SGST', 'liability', 'current_liability', 'output_sgst'],
        ['2102', 'Output IGST', 'liability', 'current_liability', 'output_igst'],
        ['2500', 'Loans', 'liability', 'long_term_liability', null],
        ['3000', 'Owner’s capital', 'equity', 'equity', null],
        ['3100', 'Owner’s drawings', 'equity', 'equity', null],
        ['3200', 'Retained earnings', 'equity', 'equity', 'retained_earnings'],
        ['4000', 'Sales', 'income', 'income', 'sales'],
        ['4100', 'Sales returns and discounts', 'income', 'income', 'sales_returns'],
        ['4500', 'Other income', 'income', 'other_income', null],
        ['4900', 'Rounding', 'income', 'other_income', 'rounding'],
        ['5000', 'Purchases', 'expense', 'cost_of_sales', 'purchases'],
    ],

    // Accounts a manual journal may not use: their balances come only from documents.
    'journal_locked_accounts' => ['receivable', 'payable'],

    'default_payment_modes' => ['Bank transfer', 'UPI', 'Cash', 'Cheque', 'Card'],

    // Expense categories a new company starts with. Each company can add, rename or delete them.
    'default_expense_categories' => [
        'Rent', 'Electricity', 'Salaries and wages', 'Travel', 'Fuel', 'Office supplies', 'Internet and phone',
        'Professional fees', 'Repairs and maintenance', 'Advertising', 'Bank charges', 'Miscellaneous',
    ],

    'estimate_statuses' => [
        'draft' => 'Draft',
        'sent' => 'Sent',
        'accepted' => 'Accepted',
        'declined' => 'Declined',
        'invoiced' => 'Invoiced',
    ],

    'bill_statuses' => [
        'open' => 'Open',
        'partially_paid' => 'Partially paid',
        'paid' => 'Paid',
    ],

    // Reasons for a credit note under GST (Section 34), printed on the note.
    'credit_note_reasons' => [
        'sales_return' => 'Sales return',
        'post_sale_discount' => 'Post-sale discount',
        'deficiency_in_services' => 'Deficiency in services',
        'correction_in_invoice' => 'Correction in invoice',
        'change_in_pos' => 'Change in place of supply',
        'finalization_of_provisional_assessment' => 'Finalisation of provisional assessment',
        'others' => 'Others',
    ],

    // Receipts and bill attachments: images or PDF, stored privately (not publicly reachable).
    'attachment_max_kb' => 5120,
    'attachment_mimes' => ['pdf', 'jpg', 'jpeg', 'png', 'webp'],

    'invoice_statuses' => [
        'draft' => 'Draft',
        'sent' => 'Sent',
        'partially_paid' => 'Partially paid',
        'paid' => 'Paid',
        'void' => 'Void',
    ],

    'currencies' => [
        'INR' => 'Indian Rupee (₹)',
    ],

    'logo_max_kb' => 1024,
    'mcp' => [
        // The KhataFlow login that Claude acts as when the local MCP server runs.
        'user_email' => env('MCP_USER_EMAIL'),
    ],

];
