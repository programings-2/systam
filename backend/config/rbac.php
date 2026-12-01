<?php

/*
|--------------------------------------------------------------------------
| RBAC definitions (single source of truth)
|--------------------------------------------------------------------------
| Permissions are independent from role names. Roles are templates that are
| copied into each tenant at provisioning time and can then be customised by
| the tenant owner without affecting other tenants.
*/

return [
    'permissions' => [
        'platform.dashboard.view' => ['platform', 'عرض لوحة منصة SQURTX'],
        'platform.tenants.view' => ['platform', 'عرض المؤسسات'],
        'platform.tenants.create' => ['platform', 'إنشاء مؤسسة'],
        'platform.tenants.suspend' => ['platform', 'تعليق مؤسسة'],
        'platform.tenants.activate' => ['platform', 'تفعيل مؤسسة'],
        'platform.plans.manage' => ['platform', 'إدارة الخطط والميزات'],
        'platform.subscriptions.manage' => ['platform', 'إدارة الاشتراكات وفواتير المنصة'],
        'platform.audit.view' => ['platform', 'عرض سجل تدقيق المنصة'],
        'platform.support.access' => ['platform', 'منح وصول دعم مؤقت'],
        'platform.staff.manage' => ['platform', 'إدارة موظفي المنصة'],

        'tenant.settings.view' => ['tenant', 'عرض إعدادات المؤسسة'],
        'tenant.settings.update' => ['tenant', 'تعديل إعدادات المؤسسة'],
        'branches.view' => ['tenant', 'عرض الفروع'],
        'branches.create' => ['tenant', 'إنشاء فرع'],
        'branches.update' => ['tenant', 'تعديل فرع'],
        'branches.archive' => ['tenant', 'أرشفة فرع'],
        'services.manage' => ['tenant', 'إدارة الخدمات والأسعار'],

        'staff.view' => ['staff', 'عرض الموظفين'],
        'staff.invite' => ['staff', 'دعوة موظف'],
        'staff.update' => ['staff', 'تعديل موظف'],
        'staff.deactivate' => ['staff', 'تعطيل موظف'],
        'roles.view' => ['staff', 'عرض الأدوار'],
        'roles.manage' => ['staff', 'إدارة الأدوار والصلاحيات'],

        'patients.view' => ['patients', 'عرض المرضى'],
        'patients.create' => ['patients', 'إضافة مريض'],
        'patients.update' => ['patients', 'تعديل مريض'],
        'patients.archive' => ['patients', 'أرشفة مريض'],
        'patients.export' => ['patients', 'تصدير بيانات المرضى'],
        'patients.merge' => ['patients', 'دمج المرضى المكررين'],
        'patients.sensitive.view' => ['patients', 'عرض الملاحظات الطبية الحساسة'],

        'appointments.view' => ['appointments', 'عرض المواعيد'],
        'appointments.create' => ['appointments', 'إنشاء موعد'],
        'appointments.update' => ['appointments', 'تعديل/إعادة جدولة موعد'],
        'appointments.cancel' => ['appointments', 'إلغاء موعد'],
        'appointments.check_in' => ['appointments', 'تسجيل وصول مريض'],
        'appointments.manage_waitlist' => ['appointments', 'إدارة قائمة الانتظار'],

        'clinical_records.view' => ['clinical', 'عرض السجل السريري'],
        'clinical_records.create' => ['clinical', 'فتح زيارة'],
        'clinical_records.update_draft' => ['clinical', 'تعديل مسودة زيارة'],
        'clinical_records.sign' => ['clinical', 'توقيع واعتماد زيارة'],
        'clinical_records.amend' => ['clinical', 'إضافة تعديل (Amendment)'],
        'odontogram.view' => ['clinical', 'عرض مخطط الأسنان'],
        'odontogram.update' => ['clinical', 'تحديث مخطط الأسنان'],
        'treatment_plans.view' => ['clinical', 'عرض خطط العلاج'],
        'treatment_plans.manage' => ['clinical', 'إدارة خطط العلاج'],

        'prescriptions.view' => ['prescriptions', 'عرض الوصفات'],
        'prescriptions.create' => ['prescriptions', 'إنشاء وصفة'],
        'prescriptions.cancel' => ['prescriptions', 'إلغاء وصفة'],

        'invoices.view' => ['finance', 'عرض الفواتير'],
        'invoices.create' => ['finance', 'إنشاء فاتورة'],
        'invoices.discount' => ['finance', 'منح خصم'],
        'invoices.void' => ['finance', 'إلغاء فاتورة بعكس'],
        'payments.view' => ['finance', 'عرض المدفوعات'],
        'payments.collect' => ['finance', 'تحصيل دفعة'],
        'payments.refund' => ['finance', 'تنفيذ رد مبلغ'],
        'cash_sessions.open' => ['finance', 'فتح صندوق'],
        'cash_sessions.close' => ['finance', 'إغلاق صندوق'],
        'financial_reports.view' => ['finance', 'عرض التقارير المالية'],
        'financial_reports.export' => ['finance', 'تصدير التقارير المالية'],

        'inventory.view' => ['inventory', 'عرض المخزون'],
        'inventory.manage' => ['inventory', 'إدارة أصناف المخزون'],
        'inventory.adjust' => ['inventory', 'تسوية المخزون'],
        'purchases.manage' => ['inventory', 'إدارة أوامر الشراء'],
        'suppliers.manage' => ['inventory', 'إدارة الموردين'],
        'lab_cases.view' => ['inventory', 'عرض حالات المختبر'],
        'lab_cases.manage' => ['inventory', 'إدارة حالات المختبر'],

        'reports.view' => ['reports', 'عرض التقارير'],
        'reports.export' => ['reports', 'تصدير التقارير'],
        'audit.view' => ['reports', 'عرض سجل التدقيق'],

        'patient_portal.access' => ['portal', 'الوصول إلى بوابة المريض'],
    ],

    'roles' => [
        'platform_admin' => [
            'name' => 'مدير منصة SQURTX',
            'platform' => true,
            'permissions' => [
                'platform.dashboard.view', 'platform.tenants.view', 'platform.tenants.create',
                'platform.tenants.suspend', 'platform.tenants.activate', 'platform.plans.manage',
                'platform.subscriptions.manage', 'platform.audit.view', 'platform.support.access',
                'platform.staff.manage',
            ],
        ],
        'platform_support' => [
            'name' => 'دعم فني SQURTX',
            'platform' => true,
            'permissions' => ['platform.dashboard.view', 'platform.tenants.view', 'platform.support.access'],
        ],
        'tenant_owner' => [
            'name' => 'مالك العيادة',
            'owner' => true,
            'permissions' => ['*'],
        ],
        'tenant_manager' => [
            'name' => 'مدير العيادة',
            'permissions' => [
                'tenant.settings.view', 'tenant.settings.update', 'branches.view', 'branches.create',
                'branches.update', 'branches.archive', 'services.manage', 'staff.view', 'staff.invite',
                'staff.update', 'staff.deactivate', 'roles.view', 'roles.manage', 'patients.view',
                'patients.create', 'patients.update', 'patients.archive', 'patients.export', 'patients.merge',
                'patients.sensitive.view', 'appointments.view', 'appointments.create', 'appointments.update',
                'appointments.cancel', 'appointments.check_in', 'appointments.manage_waitlist',
                'clinical_records.view', 'odontogram.view', 'treatment_plans.view', 'prescriptions.view',
                'invoices.view', 'invoices.create', 'invoices.discount', 'payments.view', 'payments.collect',
                'cash_sessions.open', 'cash_sessions.close', 'financial_reports.view', 'financial_reports.export',
                'inventory.view', 'inventory.manage', 'inventory.adjust', 'purchases.manage', 'suppliers.manage',
                'lab_cases.view', 'lab_cases.manage', 'reports.view', 'reports.export', 'audit.view',
            ],
        ],
        'branch_manager' => [
            'name' => 'مدير فرع',
            'permissions' => [
                'tenant.settings.view', 'branches.view', 'staff.view', 'staff.invite', 'staff.update',
                'patients.view', 'patients.create', 'patients.update', 'patients.archive', 'patients.export',
                'appointments.view', 'appointments.create', 'appointments.update', 'appointments.cancel',
                'appointments.check_in', 'appointments.manage_waitlist', 'clinical_records.view',
                'odontogram.view', 'treatment_plans.view', 'prescriptions.view', 'invoices.view',
                'payments.view', 'cash_sessions.open', 'cash_sessions.close', 'financial_reports.view',
                'inventory.view', 'inventory.manage', 'lab_cases.view', 'lab_cases.manage', 'reports.view',
                'audit.view',
            ],
        ],
        'dentist' => [
            'name' => 'طبيب أسنان',
            'permissions' => [
                'patients.view', 'patients.create', 'patients.update', 'patients.sensitive.view',
                'appointments.view', 'appointments.create', 'appointments.update',
                'clinical_records.view', 'clinical_records.create', 'clinical_records.update_draft',
                'clinical_records.sign', 'clinical_records.amend', 'odontogram.view', 'odontogram.update',
                'treatment_plans.view', 'treatment_plans.manage', 'prescriptions.view', 'prescriptions.create',
                'prescriptions.cancel', 'invoices.view', 'invoices.create', 'payments.view', 'inventory.view',
                'lab_cases.view', 'lab_cases.manage', 'reports.view',
            ],
        ],
        'dental_assistant' => [
            'name' => 'مساعد طبيب أسنان',
            'permissions' => [
                'patients.view', 'appointments.view', 'appointments.update', 'clinical_records.view',
                'odontogram.view', 'treatment_plans.view', 'prescriptions.view', 'inventory.view',
                'lab_cases.view',
            ],
        ],
        'receptionist' => [
            'name' => 'موظف استقبال',
            'permissions' => [
                'patients.view', 'patients.create', 'patients.update', 'appointments.view',
                'appointments.create', 'appointments.update', 'appointments.cancel', 'appointments.check_in',
                'appointments.manage_waitlist', 'treatment_plans.view', 'invoices.view', 'payments.view',
                'payments.collect', 'cash_sessions.open',
            ],
        ],
        'accountant' => [
            'name' => 'محاسب',
            'permissions' => [
                'patients.view', 'invoices.view', 'invoices.create', 'invoices.discount', 'invoices.void',
                'payments.view', 'payments.collect', 'payments.refund', 'cash_sessions.open',
                'cash_sessions.close', 'financial_reports.view', 'financial_reports.export', 'reports.view',
                'reports.export', 'audit.view',
            ],
        ],
        'cashier' => [
            'name' => 'أمين صندوق',
            'permissions' => [
                'patients.view', 'invoices.view', 'invoices.create', 'payments.view', 'payments.collect',
                'cash_sessions.open', 'cash_sessions.close',
            ],
        ],
        'inventory_manager' => [
            'name' => 'مسؤول مخزون',
            'permissions' => [
                'inventory.view', 'inventory.manage', 'inventory.adjust', 'purchases.manage',
                'suppliers.manage', 'reports.view',
            ],
        ],
        'lab_technician' => [
            'name' => 'فني مختبر أسنان',
            'permissions' => ['patients.view', 'lab_cases.view', 'lab_cases.manage', 'inventory.view'],
        ],
        'auditor' => [
            'name' => 'مراجع',
            'permissions' => [
                'tenant.settings.view', 'branches.view', 'staff.view', 'roles.view', 'patients.view',
                'patients.export', 'appointments.view', 'clinical_records.view', 'odontogram.view',
                'treatment_plans.view', 'prescriptions.view', 'invoices.view', 'payments.view',
                'financial_reports.view', 'financial_reports.export', 'inventory.view', 'lab_cases.view',
                'reports.view', 'reports.export', 'audit.view',
            ],
        ],
    ],

    'plan_features' => [
        'branches' => 'عدد الفروع',
        'users' => 'عدد المستخدمين النشطين',
        'doctors' => 'عدد الأطباء',
        'patients' => 'عدد المرضى',
        'storage_mb' => 'مساحة الملفات (ميجابايت)',
        'sms_reminders' => 'رسائل تذكير شهرياً',
        'patient_portal' => 'بوابة المريض',
        'reports' => 'التقارير المتقدمة',
        'lab' => 'وحدة المختبر',
        'inventory' => 'وحدة المخزون والمشتريات',
        'integrations' => 'التكاملات الخارجية',
    ],
];
