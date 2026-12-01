---
language: ar
status: وثيقة تنفيذ ملزمة
title: SQURTX Dental Cloud --- المواصفات التنفيذية النهائية
version: 1.0
---

# تعليمات إلزامية إلى OpenHands

ابنِ منتج SaaS تجارياً فعلياً لإدارة عيادات الأسنان، تملكه SQURTX وتبيعه
باشتراك شهري/سنوي. هذه الوثيقة مرجع التنفيذ. المطلوب تطبيق متكامل من
الواجهة إلى API إلى قاعدة البيانات، وليس Prototype أو صفحات شكلية.

1.  افحص المستودع والتقنيات الحالية قبل التعديل. لا تحذف أو تستبدل عملاً
    قائماً دون فحص وخطة.
2.  اقرأ الوثيقة كاملة، ثم أنشئ خطة مراحل وابدأ التنفيذ فعلياً؛ لا تتوقف
    عند الخطة.
3.  كل ميزة يجب أن تعمل من الواجهة إلى API وقاعدة البيانات والصلاحيات
    والاختبارات. ممنوع الأزرار الشكلية والبيانات الوهمية في الوظائف
    الأساسية.
4.  لا تثق في `tenant_id` القادم من المتصفح؛ استخرج المستأجر من جلسة
    المستخدم وعضويته النشطة في الخادم.
5.  طبّق عزل المستأجر والصلاحيات على كل endpoint وسجل وملف وبحث وتقرير
    وتصدير ومهمة خلفية.
6.  أنشئ migrations وFK وUnique وCheck وIndexes وSeeders وTests.
7.  لا تحذف سجلات طبية أو مالية معتمدة؛ استخدم الأرشفة والتصحيح والعكس
    مع Audit Log.
8.  لا تضع أسراراً في المستودع؛ أنشئ `.env.example`.
9.  استخدم بيانات مرضى اصطناعية فقط في الاختبار.
10. اختبر كل مرحلة وأصلح الفشل قبل الانتقال. لا تدّع نجاح اختبار لم يتم
    تشغيله.
11. وثّق الافتراضات في `docs/DECISIONS.md`. لا تخترع أسعاراً أو مزود دفع
    أو امتثالاً قانونياً.
12. إذا لم تكفِ جلسة واحدة، احفظ التقدم في `IMPLEMENTATION_STATUS.md` مع
    الخطوة التالية الدقيقة.
13. لا تعلن اكتمال المنتج أو جاهزيته للبيع إلا بعد اجتياز بوابة التسليم
    في نهاية الوثيقة.

# 1. المنتج ونطاقه

**الاسم:** SQURTX Dental Cloud.

منصة سحابية متعددة المؤسسات (Multi-Tenant). كل عيادة/مركز له بياناته
ومستخدموه وفروعه ومرضاه وسجلاته واشتراكه المستقل. لوحة SQURTX المركزية
تدير المؤسسات والخطط والاشتراكات والدعم دون وصول افتراضي للسجلات الطبية.

الوحدات المطلوبة: - المؤسسات والفروع والعضويات والمستخدمون والأدوار
والصلاحيات. - المرضى والتاريخ الطبي والحساسية والموافقات والمرفقات. -
المواعيد والتقويم والاستقبال وقائمة الانتظار. - الزيارات والسجل السريري
والتشخيصات. - مخطط الأسنان التفاعلي Odontogram. - خطط العلاج والموافقات
والإجراءات المنفذة. - الوصفات الطبية. - الفواتير والمدفوعات والإيصالات
والمرتجعات والصندوق. - الأطباء والموظفون والجداول والعمولات. - مختبر
الأسنان. - المخزون والمشتريات والموردون. - التقارير والتحليلات
والإشعارات. - بوابة المريض (يمكن إطلاقها بعد الوظائف الأساسية). -
اشتراكات SaaS وخططها واستحقاقاتها. - لوحة إدارة SQURTX. - الملفات الخاصة
والتدقيق والأمان والنسخ الاحتياطي.

لا تنفذ تشخيصاً طبياً آلياً في الإصدار الأول، ولا تكاملاً حكومياً/تأمينياً أو
دفعاً أو رسائل مدفوعة دون مزود فعلي واعتماد.

# 2. المعمارية

حافظ على التقنية الحالية إن كانت سليمة. للمشروع الجديد اعتمد Modular
Monolith: - Frontend: React + TypeScript مع RTL/LTR وتصميم متجاوب. -
Backend: Laravel API بإصدار مدعوم، أو التقنية الحالية إذا كانت مناسبة. -
Database: PostgreSQL. - Cache/Queue: Redis عند الحاجة. - Storage: ملفات
خاصة S3-compatible أو تخزين خاص بالخادم، وليس public. - API: REST JSON
تحت `/api/v1` مع OpenAPI. - Tests: Unit, Integration, API, E2E. - Docker
للتطوير، TLS ومراقبة ونسخ احتياطي للإنتاج.

قسّم النظام إلى وحدات: Identity, Tenancy, Branches, Patients, Scheduling,
Clinical, Odontogram, Treatment, Prescriptions, Billing, Cash, Staff,
Inventory, Laboratory, Reporting, Notifications, Subscriptions, Platform
Admin, Audit, Files.

## عزل المستأجرين

-   كل سجل تابع لمؤسسة يحمل `tenant_id`، وكل سجل فرعي مناسب يحمل
    `branch_id`.
-   المستخدم يعمل ضمن Membership نشطة ونطاق فروع مسموح.
-   لا تقبل tenant_id من العميل كمصدر حقيقة؛ استخرج السياق من المصادقة
    والعضوية.
-   افحص ملكية السجل في الخادم عند كل قراءة/تعديل/حذف/تنزيل.
-   طبّق النطاق في البحث والتقارير والتصدير والـ Jobs والملفات.
-   استخدم UUID، ويمكن إضافة PostgreSQL RLS كطبقة دفاع إضافية.
-   موظفو SQURTX لا يرون السجلات الطبية. دعم مؤقت يتطلب موافقة مالك
    العيادة وسبباً ومدة ونطاقاً وسجل تدقيق.

# 3. الأدوار والصلاحيات

الأدوار الافتراضية: Platform Admin، Tenant Owner، Tenant Manager، Branch
Manager، Dentist، Dental Assistant، Receptionist، Accountant، Cashier،
Inventory Manager، Lab Technician، Auditor، Patient.

استخدم Permissions مستقلة عن اسم الدور، مثل: - المنصة:
`platform.dashboard.view`, `platform.tenants.view`,
`platform.tenants.create`, `platform.tenants.suspend`,
`platform.tenants.activate`, `platform.plans.manage`,
`platform.subscriptions.manage`, `platform.audit.view`. - المؤسسة:
`tenant.settings.view`, `tenant.settings.update`, `branches.view`,
`branches.create`, `branches.update`, `branches.archive`. - الموظفون:
`staff.view`, `staff.invite`, `staff.update`, `staff.deactivate`,
`roles.view`, `roles.manage`. - المرضى: `patients.view`,
`patients.create`, `patients.update`, `patients.archive`,
`patients.export`, `patients.merge`, `patients.sensitive.view`. -
المواعيد: `appointments.view`, `appointments.create`,
`appointments.update`, `appointments.cancel`, `appointments.check_in`,
`appointments.manage_waitlist`. - السريريات: `clinical_records.view`,
`clinical_records.create`, `clinical_records.update_draft`,
`clinical_records.sign`, `clinical_records.amend`, `odontogram.view`,
`odontogram.update`, `treatment_plans.view`, `treatment_plans.manage`. -
الوصفات: `prescriptions.view`, `prescriptions.create`,
`prescriptions.cancel`. - المالية: `invoices.view`, `invoices.create`,
`invoices.discount`, `invoices.void`, `payments.view`,
`payments.collect`, `payments.refund`, `cash_sessions.open`,
`cash_sessions.close`, `financial_reports.view`,
`financial_reports.export`. - المخزون والمختبر: `inventory.view`,
`inventory.manage`, `inventory.adjust`, `purchases.manage`,
`suppliers.manage`, `lab_cases.view`, `lab_cases.manage`. - عامة:
`reports.view`, `reports.export`, `audit.view`.

أنشئ `docs/RBAC_MATRIX.md` بمصفوفة كل دور × كل صلاحية × نطاق الفروع.
الاستقبال لا يرى الملاحظات الطبية، المحاسب لا يعدل السجل السريري، الطبيب
لا ينفذ رد مبلغ دون صلاحية، ولا يمنح مستخدم صلاحية أعلى من صلاحياته. لا
يمكن إزالة المالك إلا بعد نقل الملكية.

# 4. الشاشات المطلوبة

## عامة ومصادقة

صفحة تعريف وخطط، تسجيل مؤسسة ومالك، تسجيل دخول/خروج، تحقق بريد/هاتف،
نسيت/إعادة تعيين كلمة مرور، قبول دعوة، اختيار مؤسسة/فرع، إدارة الجلسات
والأجهزة.

## إعداد المؤسسة

بيانات المؤسسة والشعار والعنوان، الفرع الرئيسي، المنطقة الزمنية والعملة
واللغة، ساعات العمل والعطلات، الغرف والكراسي، الخدمات والأسعار، إضافة
الأطباء والموظفين، دعوات الفريق، إعداد التذكيرات، اختيار الخطة.

## لوحة العيادة

مواعيد اليوم، المرضى الجدد، المنتظرون، الزيارات الجارية، الإيرادات
والمستحقات للمخولين، تنبيهات المخزون والمختبر، أداء الأطباء، فلاتر
فترة/فرع/طبيب، إجراءات سريعة.

## المرضى

قائمة وبحث بالاسم والهاتف ورقم الملف، فلاتر، إضافة وتعديل وأرشفة ودمج
مكررات. ملف المريض بتبويبات: نظرة عامة، بيانات شخصية، تاريخ طبي، حساسية،
أدوية، جهات اتصال وطوارئ، زيارات، مخطط، خطط علاج، صور ومرفقات، وصفات،
فواتير ومدفوعات، مواعيد، موافقات، سجل نشاط.

## المواعيد والاستقبال

تقويم يومي/أسبوعي/شهري حسب الطبيب/الكرسي/الفرع. إنشاء موعد بمريض وطبيب
وفرع وكرسي وخدمة ومدة. التحقق من الدوام والعطلات والتعارض. حالات:
booked, confirmed, checked_in, waiting, in_progress, completed, no_show,
cancelled. إعادة جدولة وإلغاء بسبب، قائمة انتظار، تسجيل وصول وتذكير. منع
الحجز المزدوج، ولا يسمح بالتجاوز إلا بصلاحية وسبب.

## الزيارة والسجل السريري

فتح زيارة من موعد أو بدونه، الطبيب والمساعد والفرع والكرسي، الشكوى
والتاريخ الطبي والفحص والتشخيص والإجراءات والملاحظات والمرفقات، ربط
المخطط والخطة والوصفة، مسودة ثم اعتماد باسم الطبيب والوقت. بعد التوقيع
لا يعدل الأصل؛ ينشأ Amendment مع السبب والمحتوى السابق والجديد والفاعل
والوقت.

## مخطط الأسنان Odontogram

مخطط تفاعلي للفك العلوي والسفلي، الأسنان الدائمة واللبنية، FDI افتراضياً،
اختيار السن أو السطح Mesial/Distal/Occlusal/Buccal/Lingual-Palatal بحسب
السن. حالات قابلة للتهيئة: سليم، تسوس، حشوة، تاج، علاج عصب، مفقود، خلع،
زرعة، جسر، طقم، كسر، قيد العلاج. لا تعتمد على اللون وحده؛ أظهر رمزاً
ونصاً. كل تغيير حدث تاريخي مرتبط بالمريض والزيارة والطبيب والوقت. عرض
الحالة الحالية والتاريخ، تراجع قبل الحفظ، حفظ مسودة ثم اعتماد. اختبر
اتجاه الأسنان والترقيم والأسطح في RTL.

## التشخيص وخطة العلاج

قاموس تشخيصات، خطة متعددة المراحل، بنود فيها الخدمة والسن/السطح والطبيب
والكمية والسعر والخصم والمدة والحالة. حالات: draft, proposed,
pending_approval, approved, partially_approved, rejected, in_progress,
completed, cancelled. حساب تكلفة وطباعة وموافقة المريض. لا يعتبر الإجراء
منفذاً لمجرد وجوده بالخطة.

## الوصفات

الدواء والمادة الفعالة والتركيز والشكل والجرعة والطريق والتكرار والمدة
والكمية والتعليمات، ربط بالزيارة والطبيب والمريض، تحقق وطباعة وسجل
وإلغاء بسبب. لا يقدم النظام توصية دوائية آلية.

## المالية

فاتورة من خدمات منفذة أو يدوياً بصلاحية، رقم فريد، بنود وكمية وسعر وخصم
وضريبة قابلة للتهيئة وعملة. دفعات كاملة/جزئية، إيصالات، رصيد وكشف حساب.
وسائل دفع قابلة للتهيئة. رد المبلغ عملية مستقلة. إلغاء الفاتورة
بعكس/إشعار دائن لا حذف. صندوق بفتح وإغلاق ورصيد متوقع وفعلي وفرق وسبب.
حماية Idempotency من تكرار التحصيل وسجل تدقيق.

## الموظفون والعمولات

ملف الموظف والتخصص والترخيص إن أدخلته العيادة والفروع وساعات العمل.
قواعد عمولة حسب الطبيب/الخدمة/أساس الحساب وتاريخ السريان. لا تعدل قواعد
قديمة بأثر رجعي دون تسوية.

## المختبر

طلب من زيارة/خطة، نوع العمل والأسنان والمواد واللون والتعليمات والمختبر
وتواريخ الإرسال والاستحقاق والاستلام، حالات
new/sent/in_progress/needs_revision/ready/received/cancelled، مرفقات
وتكلفة وتنبيه تأخير. شارك أقل قدر من بيانات المريض.

## المخزون والمشتريات

أصناف وتصنيفات ووحدات وSKU وحد إعادة الطلب ومخازن الفروع ودفعات وانتهاء
صلاحية. حركات استلام/صرف/تحويل/تسوية/مرتجع، موردون وأوامر شراء واستلام،
تنبيهات انخفاض وانتهاء. لا تحذف حركة؛ التصحيح بحركة عكسية. امنع المخزون
السالب افتراضياً.

## التقارير

المواعيد والحضور وعدم الحضور، المرضى الجدد والعائدون، زيارات وإجراءات
الأطباء، الإيرادات والفواتير والتحصيل والمرتجعات والخصومات والذمم،
الصندوق والمخزون والمختبر وأداء الفروع. تقارير المنصة تشمل المؤسسات
والاشتراكات وMRR/ARR عند توفر بيانات صحيحة. كل تقرير يحترم الصلاحيات
والمستأجر والفرع ويعرف المؤشر والفترة والعملة. CSV/PDF بتفويض وتسجيل
تصدير.

## بوابة المريض

دخول آمن، المواعيد، طلب موعد بانتظار موافقة العيادة، خطط معتمدة
للمشاركة، فواتير وإيصالات مسموحة، مستندات منشورة. لا تعرض السجل السريري
كاملاً افتراضياً.

## لوحة SQURTX

مؤشرات المؤسسات النشطة/التجريبية/الموقوفة والاشتراكات والإيراد، قائمة
المؤسسات والبحث وملف المؤسسة والفروع والمالك والخطة والاستخدام، إدارة
الخطط والحدود والميزات، الاشتراكات والتجديد والتعليق والاستئناف وفواتير
المنصة، تسجيل دفعة يدوية بمرجع وإيصال، الدعم والإشعارات العامة وFeature
Flags وسجل موظفي المنصة. لا تعرض بيانات المرضى. وصول الدعم مؤقت بموافقة
ونطاق وسبب وتدقيق.

# 5. Use Cases أساسية

1.  **تسجيل مؤسسة:** تحقق بيانات المالك، إنشاء Tenant وفرع رئيسي
    وMembership Owner، ربط الخطة/التجربة، تطبيق الحدود، ثم Onboarding.
2.  **دعوة موظف:** تحقق صلاحية الداعي، إنشاء token عشوائي مخزن hash
    ومحدود المدة والاستخدام، قبول الدعوة وربط الحساب والعضوية.
3.  **تسجيل مريض:** البحث أولاً، إدخال البيانات والموافقة، توليد رقم ملف
    فريد ضمن Tenant.
4.  **حجز موعد:** اختيار مريض وطبيب وفرع وكرسي وخدمة ووقت، التحقق من
    الدوام والتعارض ثم الحفظ والتذكير.
5.  **زيارة:** تسجيل الوصول، فتح الزيارة، الفحص والتشخيص والمخطط
    والإجراء، حفظ ثم توقيع.
6.  **خطة علاج:** إضافة بنود وتسعير، موافقة/رفض المريض، جدولة المقبول،
    تسجيل التنفيذ بزيارة.
7.  **تحصيل:** فتح فاتورة، إدخال مبلغ وطريقة، التحقق، إنشاء Payment
    وReceipt وتحديث الرصيد في Transaction، ربط الصندوق، Idempotency.
8.  **إغلاق صندوق:** حساب المتوقع، إدخال الفعلي، حساب الفرق وطلب السبب
    واعتماد الإغلاق.
9.  **تعليق اشتراك:** تطبيق Grace Period والحدود، إبقاء البيانات، السماح
    بإدارة الاشتراك والتصدير وفق السياسة وتسجيل السبب.
10. **نسخ واستعادة:** نسخ مشفر لقاعدة البيانات والملفات، فحص، تنبيه،
    استعادة اختبارية ببيئة منفصلة.

# 6. قاعدة البيانات وERD

استخدم PostgreSQL وUUID. الأموال `NUMERIC(12,2)` لا FLOAT، الأحداث
`TIMESTAMPTZ`، الميلاد `DATE`. كل جدول Tenant-scoped يحمل `tenant_id`،
وكل سجل فرعي مناسب يحمل `branch_id`. أنشئ FK/Unique/Check/Indexes. لا
تكتفِ بوصف العلاقات؛ فرضها في قاعدة البيانات. أنشئ `docs/ERD.md` برسوم
Mermaid مقسمة، و`docs/DATA_DICTIONARY.md` بكل عمود ونوع وقيد وفهرس يطابق
migrations.

## جداول الهوية والمنصة

-   `users`: id UUID PK, name, email nullable unique normalized, phone
    nullable, password_hash, email_verified_at, phone_verified_at,
    status, last_login_at, timestamps.
-   `tenants`: id, name, slug unique, legal_name, phone, email,
    country_code, timezone, default_locale, default_currency, status,
    timestamps, archived_at.
-   `branches`: id, tenant_id FK, name, code, phone, address, timezone,
    is_primary, status, timestamps; unique(tenant_id,code)، فرع رئيسي
    فعال واحد.
-   `memberships`: id, tenant_id FK, user_id FK, status, is_owner,
    joined_at, timestamps; unique(tenant_id,user_id).
-   `membership_branches`: membership_id FK, branch_id FK, composite PK؛
    تحقق من نفس tenant.
-   `roles`: id, tenant_id nullable, name, is_system.
-   `permissions`: id, key unique, description.
-   `role_permissions`: role_id FK, permission_id FK, composite PK.
-   `membership_roles`: membership_id FK, role_id FK, composite PK.
-   `invitations`: id, tenant_id, email/phone, token_hash, role_id,
    status, expires_at, accepted_at, created_by, created_at.
-   `user_sessions`: id, user_id, tenant_id nullable, session_hash,
    ip_address, user_agent, expires_at, revoked_at, created_at.
-   `tenant_settings`: tenant_id PK/FK, settings JSONB, updated_by,
    updated_at؛ لا أسرار في JSON.
-   `branch_settings`: branch_id PK/FK, working_hours JSONB,
    holiday_settings JSONB, updated_at.
-   `plans`: id, code unique, name, description, billing_interval, price
    NUMERIC, currency, is_active.
-   `plan_features`: id, plan_id FK, feature_key, feature_value JSONB,
    unique(plan_id,feature_key).
-   `subscriptions`: id, tenant_id, plan_id, status, trial_ends_at,
    current_period_start/end, cancel_at_period_end, cancelled_at,
    timestamps.
-   `platform_invoices`: id, tenant_id, subscription_id, invoice_number,
    amount, currency, status, issued_at, due_at, paid_at.
-   `platform_payments`: id, tenant_id, platform_invoice_id, amount,
    method, reference, status, recorded_by, recorded_at.
-   `tenant_usage_counters`: id, tenant_id, feature_key, period_key,
    usage_count, unique(tenant_id,feature_key,period_key).

## المؤسسة والموظفون

-   `rooms`: id, tenant_id, branch_id, name, chair_code, status,
    unique(branch_id,name).
-   `staff_profiles`: id, tenant_id, user_id, employee_code, job_title,
    specialty, license_number, employment_status, hire_date, timestamps.
-   `staff_branch_assignments`: id, tenant_id, staff_profile_id,
    branch_id, starts_at, ends_at.
-   `doctor_schedules`: id, tenant_id, branch_id, doctor_user_id,
    weekday CHECK 0..6, start_time, end_time, effective_from/to, CHECK
    start\<end.

## المرضى والسريريات

-   `patients`: id, tenant_id, primary_branch_id nullable,
    medical_record_no, first_name, middle_name, last_name,
    date_of_birth, sex, phone, email, address, emergency_contact JSONB,
    status, created_by, timestamps, archived_at;
    unique(tenant_id,medical_record_no).
-   `patient_contacts`: id, tenant_id, patient_id, name, relationship,
    phone, is_emergency.
-   `patient_medical_histories`: id, tenant_id, patient_id,
    condition_name, details, status, recorded_by, recorded_at.
-   `patient_allergies`: id, tenant_id, patient_id, substance, reaction,
    severity, status, created_at.
-   `patient_medications`: id, tenant_id, patient_id, medication_name,
    dose, start_date, end_date, status.
-   `consents`: id, tenant_id, patient_id, consent_type, version,
    status, signed_by_name, signed_at, evidence_file_id nullable,
    created_at.
-   `visits`: id, tenant_id, branch_id, patient_id, appointment_id
    nullable, doctor_user_id, assistant_user_id nullable, room_id
    nullable, visit_number, chief_complaint, clinical_notes, status,
    started_at, ended_at, signed_at, signed_by, created_by, timestamps;
    unique(tenant_id,visit_number).
-   `visit_amendments`: id, tenant_id, visit_id, original_content JSONB,
    amended_content JSONB, reason, amended_by, amended_at.
-   `diagnoses`: id, tenant_id nullable (قاموس عام أو خاص), code, name,
    description, is_active.
-   `visit_diagnoses`: id, tenant_id, visit_id, diagnosis_id, tooth_code
    nullable, surface_code nullable, notes, created_by, created_at.
-   `patient_files`: id, tenant_id, patient_id, visit_id nullable,
    file_object_id, category, description, uploaded_by, created_at.

## المخطط السني

-   `tooth_definitions`: code VARCHAR(4) PK (FDI), dentition
    permanent/primary, arch upper/lower, position, display_name,
    is_active.
-   `odontogram_conditions`: id, tenant_id nullable, code, name,
    category, display_color, display_symbol, is_active.
-   `odontogram_events`: id, tenant_id, patient_id, visit_id nullable,
    tooth_code FK, surface_code, condition_id FK, event_type
    set/clear/note, notes, effective_at, recorded_by, created_at. سجل
    تاريخي لا يمحى صامتاً.
-   `odontogram_snapshots`: id, tenant_id, patient_id, visit_id
    nullable, snapshot JSONB, created_by, created_at.

## الخدمات والعلاج والوصفات

-   `services`: id, tenant_id, code, name, category,
    default_duration_minutes, default_price NUMERIC, is_active.
-   `treatment_plans`: id, tenant_id, branch_id, patient_id, visit_id
    nullable, plan_number, status, subtotal, discount_total, tax_total,
    total NUMERIC, created_by, approved_at, timestamps;
    unique(tenant_id,plan_number).
-   `treatment_plan_items`: id, tenant_id, plan_id, service_id,
    tooth_code, surface_code, description, quantity NUMERIC, unit_price
    NUMERIC, discount NUMERIC, status, assigned_doctor_id nullable,
    performed_visit_id nullable.
-   `treatment_approvals`: id, tenant_id, plan_id, decision,
    approved_by_name, approved_at, method, notes.
-   `prescriptions`: id, tenant_id, patient_id, visit_id,
    prescription_number, doctor_user_id, status, issued_at,
    cancelled_at, cancel_reason; unique(tenant_id,prescription_number).
-   `prescription_items`: id, tenant_id, prescription_id,
    medication_name, active_ingredient, strength, dosage_form, dose,
    route, frequency, duration, quantity, instructions.

## المواعيد

-   `appointments`: id, tenant_id, branch_id, patient_id,
    doctor_user_id, room_id nullable, service_id nullable,
    appointment_number, starts_at TIMESTAMPTZ, ends_at TIMESTAMPTZ,
    status, source, reason, cancel_reason, created_by, timestamps; CHECK
    ends\>starts, unique(tenant_id,appointment_number). امنع تداخل
    الطبيب والكرسي بقيد exclusion أو transaction lock.
-   `appointment_status_history`: id, tenant_id, appointment_id,
    from_status, to_status, reason, changed_by, changed_at.
-   `waitlist_entries`: id, tenant_id, branch_id, patient_id,
    preferred_doctor_id nullable, preferred_date, status, notes,
    created_at.

## المالية

-   `invoices`: id, tenant_id, branch_id, patient_id, visit_id nullable,
    invoice_number, currency, subtotal, discount_total, tax_total,
    total, paid_total, balance_due NUMERIC, status, issued_at, due_at,
    created_by, timestamps; unique(tenant_id,invoice_number).
-   `invoice_items`: id, tenant_id, invoice_id, service_id nullable,
    description, quantity NUMERIC, unit_price, discount_amount,
    tax_amount, line_total, treatment_plan_item_id nullable.
-   `payments`: id, tenant_id, branch_id, patient_id, invoice_id,
    payment_number, amount NUMERIC CHECK \>0, currency, method,
    reference, status, received_by, received_at, idempotency_key; unique
    tenant/payment_number وunique جزئي لمفتاح idempotency.
-   `refunds`: id, tenant_id, payment_id, amount NUMERIC CHECK \>0,
    reason, status, refunded_by, refunded_at.
-   `receipts`: id, tenant_id, payment_id, receipt_number, issued_at,
    file_object_id nullable.
-   `cash_sessions`: id, tenant_id, branch_id, opened_by,
    opening_amount, expected_amount, counted_amount, difference_amount
    NUMERIC, status, opened_at, closed_at, closed_by.
-   `cash_movements`: id, tenant_id, cash_session_id, movement_type,
    amount NUMERIC CHECK \>0, source_type, source_id, description,
    created_by, created_at.
-   `doctor_commission_rules`: id, tenant_id, doctor_user_id, service_id
    nullable, calculation_basis, rate NUMERIC, effective_from,
    effective_to.
-   `commission_entries`: id, tenant_id, doctor_user_id,
    invoice_item_id, basis_amount, commission_amount, status,
    created_at.

## المختبر والمخزون

-   `dental_labs`: id, tenant_id, name, contact_name, phone, address,
    status.
-   `lab_cases`: id, tenant_id, branch_id, patient_id, visit_id
    nullable, lab_id, case_number, case_type, shade, instructions,
    status, sent_at, expected_at, received_at, cost NUMERIC, timestamps.
-   `suppliers`: id, tenant_id, name, phone, email, address, status.
-   `inventory_items`: id, tenant_id, sku, name, category, unit,
    reorder_level NUMERIC, is_active; unique(tenant_id,sku).
-   `inventory_batches`: id, tenant_id, item_id, branch_id,
    batch_number, quantity_received NUMERIC, quantity_remaining NUMERIC,
    unit_cost NUMERIC, expires_on DATE, received_at.
-   `inventory_movements`: id, tenant_id, branch_id, item_id, batch_id
    nullable, movement_type, quantity NUMERIC, unit_cost,
    reference_type, reference_id, reason, created_by, created_at.
-   `purchase_orders`: id, tenant_id, branch_id, supplier_id,
    order_number, status, subtotal, total, ordered_at, received_at,
    created_by.
-   `purchase_order_items`: id, tenant_id, purchase_order_id, item_id,
    quantity NUMERIC, unit_cost NUMERIC, received_quantity NUMERIC.

## الملفات والتدقيق والإشعارات

-   `file_objects`: id, tenant_id nullable, storage_disk, storage_key,
    original_name, mime_type, size_bytes, checksum_sha256, is_private,
    uploaded_by, created_at. لا رابط عام دائم.
-   `notifications`: id, tenant_id nullable, user_id, channel,
    template_key, payload JSONB, status, sent_at, created_at.
-   `notification_preferences`: id, tenant_id, user_id, channel,
    event_key, enabled; unique(tenant_id,user_id,channel,event_key).
-   `audit_logs`: id, tenant_id nullable, actor_user_id nullable,
    actor_type, action, entity_type, entity_id, branch_id, ip_address,
    user_agent, metadata JSONB, created_at. لا تسجل أسراراً أو محتوى طبياً
    كاملاً غير لازم.
-   `support_access_grants`: id, tenant_id, requested_by, approved_by,
    support_user_id, scope JSONB, reason, starts_at, expires_at,
    revoked_at.

العلاقات: Tenant 1:N Branches/Memberships/Patients؛ User 1:N
Memberships؛ Membership N:N Branches/Roles؛ Role N:N Permissions؛
Patient 1:N Visits/Appointments/Plans/Invoices/Prescriptions/Odontogram
Events؛ Visit 1:N Diagnoses/Plans/Prescriptions/Files/Odontogram Events؛
Plan 1:N Items؛ Invoice 1:N Items/Payments؛ Payment 1:N Refunds؛
Subscription N:1 Plan؛ Inventory Item 1:N Batches/Movements.

# 7. API

Base `/api/v1`, JSON, مصادقة وتفويض ونطاق Tenant/Branch لكل endpoint.
Pagination موحدة، فرز من قائمة سماح، أخطاء
`{code,message,details,request_id}`، Rate Limiting، Idempotency للعمليات
المالية، OpenAPI كامل.

-   Auth: `POST /auth/register`, `/login`, `/logout`,
    `/forgot-password`, `/reset-password`, `/verify-contact`;
    `GET /auth/me`, `/auth/sessions`; `DELETE /auth/sessions/{id}`.
-   Tenant: `GET/PATCH /tenant`; `GET/POST /branches`;
    `GET/PATCH /branches/{id}`; `POST /branches/{id}/archive`.
-   Staff/Roles: `GET/POST /staff`; `GET/PATCH /staff/{id}`;
    `POST /staff/invitations`; `POST /invitations/accept`;
    `GET/POST /roles`; `PATCH/DELETE /roles/{id}`; `GET /permissions`.
-   Patients: `GET/POST /patients`; `GET/PATCH /patients/{id}`;
    `POST /patients/{id}/archive`; `POST /patients/merge`;
    `GET/POST /patients/{id}/medical-history`;
    `GET/POST /patients/{id}/allergies`;
    `GET/POST /patients/{id}/files`; `GET /patients/{id}/statement`.
-   Appointments: `GET/POST /appointments`;
    `GET/PATCH /appointments/{id}`;
    `POST /appointments/{id}/confirm|check-in|cancel|complete`;
    `GET /schedule/availability`; `GET/POST /waitlist`.
-   Clinical: `GET /patients/{id}/visits`; `POST /visits`;
    `GET/PATCH /visits/{id}`; `POST /visits/{id}/sign|close|amendments`;
    `GET/POST /visits/{id}/diagnoses`.
-   Odontogram: `GET /patients/{id}/odontogram`;
    `GET /patients/{id}/odontogram/history`;
    `POST /patients/{id}/odontogram/events`;
    `POST /visits/{id}/odontogram/snapshot`.
-   Treatment: `GET/POST /treatment-plans`;
    `GET/PATCH /treatment-plans/{id}`;
    `POST /treatment-plans/{id}/approve`;
    `POST /treatment-plans/{id}/items/{item}/complete`.
-   Prescriptions: `GET/POST /prescriptions`; `GET /prescriptions/{id}`;
    `POST /prescriptions/{id}/cancel`.
-   Laboratory: `GET/POST /lab-cases`; `GET/PATCH /lab-cases/{id}`;
    `POST /lab-cases/{id}/send|receive`.
-   Finance: `GET/POST /invoices`; `GET /invoices/{id}`;
    `POST /invoices/{id}/issue|void`; `GET/POST /payments`;
    `GET /payments/{id}`; `POST /payments/{id}/refunds`;
    `GET /receipts/{id}`.
-   Cash: `POST /cash-sessions/open`; `POST /cash-sessions/{id}/close`;
    `GET /cash-sessions/{id}`.
-   Inventory: `GET/POST /inventory/items`;
    `GET/PATCH /inventory/items/{id}`; `GET /inventory/stock`;
    `POST /inventory/movements`; `GET/POST /suppliers`;
    `GET/POST /purchase-orders`; `POST /purchase-orders/{id}/receive`.
-   Reports:
    `GET /reports/overview|appointments|clinical-activity|revenue|inventory`;
    `POST /reports/exports`.
-   Subscription: `GET /subscription`; `GET /subscription/plans`;
    `POST /subscription/change-plan|cancel`;
    `GET /subscription/invoices`.
-   Platform:
    `GET /platform/dashboard|tenants|subscriptions|audit-logs`;
    `GET/PATCH /platform/tenants/{id}`;
    `POST /platform/tenants/{id}/suspend|activate`;
    `GET/POST /platform/plans`; `GET/PATCH /platform/plans/{id}`;
    `POST /platform/subscriptions/{id}/record-payment`;
    `POST /platform/support-access-grants`.

لكل endpoint وثّق request/response schemas والتحقق والأخطاء والصلاحية
المطلوبة. القائمة حد أدنى.

# 8. الاشتراكات

خطط قابلة للتعديل من لوحة SQURTX (مثلاً Starter/Professional/Enterprise)،
لا تثبت الأسعار بالكود. الحدود: الفروع، المستخدمون، الأطباء، المرضى،
مساحة الملفات، رسائل التذكير، بوابة المريض، التقارير، المختبر والمخزون
والتكاملات. أنشئ Entitlements Service مركزية. عند تجاوز الحد امنع إنشاء
موارد جديدة دون حذف الموجود. خفض الخطة يطبق فترة انتقالية. ابدأ بتسجيل
دفعات يدوية، وصمم Adapter لمزود دفع مستقبلي. لا تخزن بيانات البطاقات ولا
تفترض مزوداً متاحاً في اليمن دون تحقق.

# 9. الأمن والخصوصية والملفات

-   Hash قوي لكلمات المرور، MFA لموظفي المنصة ذوي الامتيازات، Rate
    Limiting، حماية CSRF/XSS/SQLi/SSRF.
-   TLS في الإنتاج، تشفير النسخ والتخزين، أسرار خارج المستودع.
-   ملفات طبية خاصة، روابط تنزيل مؤقتة بعد فحص الصلاحية، اسم تخزين
    عشوائي، تحقق MIME والحجم والنوع ومنع تنفيذ الملفات.
-   Audit للأحداث الحساسة: الدخول، الأدوار، السجل والمخطط والوصفات،
    الملفات، الفواتير والمدفوعات والمرتجعات والصندوق والاشتراكات
    والتصدير والدعم.
-   لا يستطيع المستخدم العادي تعديل Audit Logs.
-   لا تدّع امتثالاً قانونياً دون تدقيق. سياسة الاحتفاظ والتصدير والحذف
    تتبع القوانين المنطبقة.
-   Queue للإشعارات والتذكيرات والتقارير مع retry آمن دون تكرار. قنوات
    داخلية وبريد وSMS/WhatsApp عند توفر مزود. لا ترسل بيانات طبية حساسة
    لمزود خارجي.
-   التقارير تعرّف KPIs: نسبة الحضور، عدم الحضور، المرضى الجدد، الزيارات،
    الفواتير، صافي التحصيل (المدفوعات ناقص المرتجعات)، الذمم، متوسط
    الزيارة، إنتاجية الطبيب، المخزون، MRR/ARR. لا تخلط الفواتير بالنقد
    المحصل.

# 10. المتطلبات غير الوظيفية والنسخ الاحتياطي

-   RTL/LTR، متجاوب، حالات تحميل/فراغ/خطأ/نجاح، وصول لوحة مفاتيح وتباين
    واضح.
-   Pagination وفهارس وتجنب N+1 وCache معزول حسب Tenant.
-   معاملات للعمليات المركبة وحماية التزامن والتكرار.
-   Health checks للتطبيق وقاعدة البيانات والـ Queue والتخزين، Logs
    منظمة دون أسرار أو بيانات طبية.
-   نسخ آلي مشفر لقاعدة البيانات والملفات، نسخة خارج خادم الإنتاج، سياسة
    احتفاظ يومية/أسبوعية/شهرية، تنبيه فشل، اختبار استعادة في بيئة
    منفصلة، توثيق RPO/RTO. أنشئ `docs/BACKUP_RESTORE.md` بأوامر حقيقية.

# 11. الاختبارات الإلزامية

## عزل Tenant A/B --- مانع إطلاق

أنشئ مؤسستين ومستخدمين منفصلين. اختبر أن A لا يستطيع عرض/تعديل/أرشفة
بيانات B عبر UUID أو تغيير tenant_id/branch_id أو البحث أو التقارير أو
التصدير أو Job أو ملف أو رابط تنزيل. اختبر المرضى والزيارات والمخطط
والوصفات والمواعيد والفواتير والمدفوعات. اختبر عضوية معطلة. يجب أن تفشل
المحاولة دون كشف وجود السجل. أي فشل يمنع الإطلاق.

## صلاحيات

الاستقبال لا يرى الملاحظات الطبية؛ المحاسب لا يعدل السجل السريري؛ الطبيب
لا ينفذ Refund دون صلاحية؛ المستخدم لا يصل لفرع غير مسموح؛ لا يمنح
صلاحية أعلى من صلاحياته؛ تعطيل العضوية يلغي الوصول.

## المواعيد

منع تداخل الطبيب والكرسي، احترام الدوام والعطلات، اختبار طلبين متزامنين،
صحة timezone، منع انتقال حالة غير مسموح.

## السجل والمخطط

الزيارة الموقعة لا تعدل مباشرة، Amendment بسبب وفاعل ووقت، صحة FDI
والدائمة واللبنية والأسطح، التاريخ لا يمحى، RTL لا يعكس الأسنان.

## المالية والاشتراك

المجاميع صحيحة، الدفعة الجزئية تحدث الرصيد، منع صفر/سالب والتكرار، مجموع
المرتجعات لا يتجاوز الدفعة، لا حذف لفاتورة صادرة، الصندوق يطابق الحركات،
حدود الخطة صحيحة، تعليق الاشتراك لا يحذف البيانات، التجديد لا يكرر
فاتورة/دفعة.

## الملفات والإطلاق

منع نوع/حجم ملف غير مسموح، منع تنزيل بلا صلاحية، انتهاء الروابط، لا
أسرار في Logs.
Unit/Integration/API/E2E/Security/Concurrency/Backup-Restore. نجاح
سيناريو التسجيل إلى فاتورة وتحصيل، وسيناريو موعد إلى زيارة ومخطط وخطة،
وسيناريو إدارة اشتراك من SQURTX. لا أخطاء بناء أو migrations، تشغيل على
بيئة نظيفة، لا أزرار وهمية أو بيانات تجريبية في الإنتاج، RTL/LTR
والطباعة تعمل.

# 12. مراحل التنفيذ

1.  فحص المستودع والتقنيات وإنشاء `docs/IMPLEMENTATION_PLAN.md`.
2.  الأساس التقني والمصادقة والواجهة وقاعدة البيانات والمهاجرات.
3.  Multi-Tenancy والفروع والعضويات والصلاحيات واختبارات العزل.
4.  المرضى والمواعيد والاستقبال ومنع التعارض.
5.  الزيارات والسجل الطبي والمخطط والمرفقات والتوقيع.
6.  التشخيص وخطط العلاج والوصفات.
7.  الفواتير والمدفوعات والإيصالات والمرتجعات والصندوق والعمولات.
8.  المختبر والمخزون والمشتريات والتقارير.
9.  الاشتراكات والاستحقاقات ولوحة SQURTX.
10. الأمن والنسخ والاستعادة والمراقبة والأداء.
11. UAT والإطلاق.

لا تتجاوز مرحلة إذا فشلت اختبارات العزل أو الصلاحيات أو سلامة البيانات.

# 13. التوثيق المطلوب

أنشئ وحدث: - `README.md` تشغيل واختبار ونشر. - `docs/ARCHITECTURE.md` -
`docs/ERD.md` - `docs/DATA_DICTIONARY.md` - `docs/API.md` أو OpenAPI. -
`docs/RBAC_MATRIX.md` - `docs/SECURITY.md` - `docs/BACKUP_RESTORE.md` -
`docs/TEST_PLAN.md` - `docs/IMPLEMENTATION_PLAN.md` -
`docs/DECISIONS.md` - `IMPLEMENTATION_STATUS.md` -
`FINAL_DELIVERY_REPORT.md`

# 14. بوابة التسليم النهائي Definition of Done

لا تعلن المنتج نهائياً أو جاهزاً للبيع إلا إذا: - \[ \] Multi-Tenant حقيقي
وعزل بيانات مؤكد باختبارات A/B. - \[ \] عدة فروع ونطاق وصول حسب الفرع. -
\[ \] مصادقة ودعوات وأدوار وصلاحيات دقيقة. - \[ \] المرضى والتاريخ الطبي
والحساسية والمرفقات. - \[ \] مواعيد وتقويم ومنع تعارض واستقبال وقائمة
انتظار. - \[ \] زيارات وسجل طبي وتوقيع وAmendments. - \[ \] مخطط سني
تفاعلي FDI للدائمة واللبنية والأسطح والتاريخ. - \[ \] تشخيصات وخطط علاج
وموافقات وإجراءات ووصفات. - \[ \] فواتير ومدفوعات جزئية وإيصالات
ومرتجعات وصندوق. - \[ \] موظفون وجداول وعمولات ومختبر ومخزون ومشتريات. -
\[ \] تقارير وتصدير محكوم بالصلاحيات. - \[ \] خطط SaaS وEntitlements
واشتراكات وفواتير منصة. - \[ \] لوحة SQURTX وسجل تدقيق وملفات خاصة
وإشعارات. - \[ \] كل اختبارات العزل والصلاحيات والمالية والتزامن
ناجحة. - \[ \] لا ثغرات حرجة/عالية غير معالجة. - \[ \] النسخ الاحتياطي
والاستعادة مجربان. - \[ \] لا أسرار بالمستودع ولا بيانات تجريبية
بالإنتاج. - \[ \] لا أزرار وهمية في الوظائف الأساسية. - \[ \] البناء
والمهاجرات والاختبارات تعمل. - \[ \] README يشغل المشروع على بيئة
نظيفة. - \[ \] RTL/LTR والطباعة متحققان. - \[ \] التوثيق الفني كامل.

أي بند غير مكتمل يعني أن النسخة لم تحقق تعريف التسليم النهائي.

# 15. تقرير التسليم النهائي

أنشئ `FINAL_DELIVERY_REPORT.md`: التقنيات والمعمارية، الوحدات المنفذة
وغير المنفذة، الجداول والمهاجرات، نتائج الاختبارات، نتائج عزل A/B
والصلاحيات، نتائج النسخ والاستعادة، طريقة التشغيل والنشر، متغيرات
البيئة، حسابات الاختبار، المخاطر والقيود، قرارات SQURTX التي تحتاج
اعتماداً. لا تكتب "جاهز للبيع" إلا إذا أثبتت النتائج الفعلية ذلك.

# ابدأ الآن

افحص المستودع الحالي، أنشئ خطة التنفيذ وملفات التوثيق، ثم ابدأ التنفيذ
الفعلي مرحلة بعد مرحلة. لا تكتفِ بتقرير أو واجهات. استمر ذاتياً في كل ما
يمكن تنفيذه، واطلب قراراً فقط عندما تحتاج اعتماداً تجارياً/قانونياً أو
بيانات اعتماد خارجية. المخرج النهائي منتج SQURTX Dental Cloud حقيقي،
متعدد العيادات والفروع، آمن، مختبر، موثق، قابل للنشر والبيع باشتراك.
