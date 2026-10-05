<?php

return [

    'trial_days' => (int) env('VECNA_TRIAL_DAYS', 14),

    'grace_days' => (int) env('VECNA_GRACE_DAYS', 7),

    'sales_email' => env('VECNA_SALES_EMAIL', 'sales@vecna.co.ke'),

    'support_email' => env('VECNA_SUPPORT_EMAIL', 'support@vecna.co.ke'),

    /*
    | Business modules. Each can be enabled per subscription plan and is protected
    | by "{key}.view" and "{key}.manage" permissions inside the tenant.
    */
    'modules' => [
        'inventory' => 'Inventory',
        'pos' => 'Point of Sale',
        'sales' => 'Sales & Invoicing',
        'purchasing' => 'Purchasing',
        'finance' => 'Accounting & Finance',
        'crm' => 'Customers & CRM',
        'hr' => 'HR & Payroll',
        'reports' => 'Reports & Analytics',
    ],

    /*
    | Extra permissions beyond {module}.view / {module}.manage.
    */
    'extra_permissions' => [
        'pos.void' => 'Void POS sales',
        'finance.post' => 'Post and reverse journal entries',
        'finance.approve' => 'Approve expenses and bills',
        'payroll.process' => 'Process and approve payroll',
        'users.manage' => 'Manage users and roles',
        'settings.manage' => 'Manage company settings',
    ],

    /*
    | Plan limits understood by the platform. -1 means unlimited.
    */
    'plan_limits' => [
        'max_users' => 'Users',
        'max_locations' => 'Locations / branches',
        'max_employees' => 'Employees on payroll',
    ],

    /*
    | Payment methods and the ledger account (by system key) that receives the money.
    */
    'payment_methods' => [
        'cash' => ['label' => 'Cash', 'account' => 'cash_on_hand'],
        'mpesa' => ['label' => 'M-Pesa', 'account' => 'mpesa'],
        'bank' => ['label' => 'Bank transfer', 'account' => 'bank'],
        'card' => ['label' => 'Card', 'account' => 'card_clearing'],
        'cheque' => ['label' => 'Cheque', 'account' => 'bank'],
    ],

    /*
    | Billing for Vecna subscriptions (central). Webhook callback URLs embed this
    | secret so that forged callbacks are rejected.
    */
    /*
    | Extra seeders run for every new workspace after the core baseline (module defaults).
    */
    'tenant_seeders' => [
        'Modules\\HR\\Database\\Seeders\\LeaveTypeSeeder',
    ],

    /*
    | Documents whose create/update/delete events are written to the financial audit log
    | (in addition to the workflow events their services record).
    */
    'audited_models' => [
        'Modules\\Purchasing\\Models\\PurchaseOrder',
        'Modules\\Purchasing\\Models\\GoodsReceived',
        'Modules\\Purchasing\\Models\\Bill',
        'Modules\\Purchasing\\Models\\BillPayment',
    ],

    'billing' => [
        'mpesa_callback_secret' => env('MPESA_CALLBACK_SECRET'),
    ],

];
