<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

final class ApiExceptionRenderer
{
    private const MESSAGES = [
        'UNAUTHENTICATED' => 'يجب تسجيل الدخول للمتابعة',
        'ACCOUNT_DISABLED' => 'الحساب غير مفعّل',
        'NO_ACTIVE_MEMBERSHIP' => 'لا توجد عضوية نشطة في أي عيادة',
        'TENANT_SUSPENDED' => 'العيادة موقوفة، يرجى التواصل مع الدعم',
        'BRANCH_FORBIDDEN' => 'لا تملك صلاحية الوصول إلى هذا الفرع',
        'TENANT_FORBIDDEN' => 'لا تملك صلاحية الوصول إلى هذه العيادة',
        'PERMISSION_DENIED' => 'لا تملك الصلاحية لتنفيذ هذا الإجراء',
        'PLATFORM_ONLY' => 'هذه العملية متاحة لموظفي منصة SQURTX فقط',
        'SUBSCRIPTION_INACTIVE' => 'الاشتراك غير نشط. يمكنك القراءة والتصدير وتجديد الاشتراك',
        'FEATURE_NOT_IN_PLAN' => 'هذه الميزة غير متاحة في خطتك الحالية',
        'PLAN_LIMIT_REACHED' => 'تم الوصول إلى الحد الأقصى لخطتك الحالية',
        'NOT_FOUND' => 'العنصر المطلوب غير موجود',
        'VALIDATION_ERROR' => 'البيانات المدخلة غير صحيحة',
        'CONFLICT' => 'تعارض في البيانات، حاول مرة أخرى',
        'APPOINTMENT_CONFLICT' => 'يوجد تعارض في الموعد مع موعد آخر لنفس الطبيب أو الكرسي',
        'DATA_CONSTRAINT' => 'البيانات لا تحقق قيود النظام',
        'REFERENCE_ERROR' => 'السجل المرتبط غير موجود',
        'METHOD_NOT_ALLOWED' => 'طريقة الطلب غير مسموحة',
        'RATE_LIMITED' => 'عدد الطلبات كبير، يرجى المحاولة لاحقاً',
        'SERVER_ERROR' => 'حدث خطأ غير متوقع في الخادم',
        'INSUFFICIENT_STOCK' => 'الكمية المتاحة في المخزون غير كافية',
        'INVALID_STATE_TRANSITION' => 'لا يمكن الانتقال إلى هذه الحالة من الحالة الحالية',
        'SUBSCRIPTION_REQUIRED' => 'لا يوجد اشتراك نشط لهذه العيادة',
        'INVALID_CREDENTIALS' => 'البريد الإلكتروني أو كلمة المرور غير صحيحة',
        'INVALID_TOKEN' => 'الرمز غير صالح أو منتهي الصلاحية',
        'INVITATION_INVALID' => 'الدعوة غير صالحة أو تم استخدامها',
        'INVITATION_EXPIRED' => 'انتهت صلاحية الدعوة',
        'INVITATION_EMAIL_EXISTS' => 'يوجد حساب بهذا البريد، استخدم كلمة المرور الحالية أو استعادة كلمة المرور',
        'INVITATION_ALREADY_PENDING' => 'توجد دعوة معلّقة لهذا البريد',
        'OWNER_PROTECTED' => 'لا يمكن تعديل أو تعطيل حساب مالك العيادة',
        'OWNER_ROLE_INVITE' => 'لا يمكن دعوة مستخدم بدور مالك العيادة',
        'PERMISSION_ESCALATION' => 'لا يمكنك منح صلاحيات أعلى من صلاحياتك',
        'SYSTEM_ROLE_IMMUTABLE' => 'لا يمكن تعديل أو حذف دور نظامي',
        'ROLE_IN_USE' => 'لا يمكن حذف دور مستخدم حالياً',
        'LAST_BRANCH' => 'لا يمكن أرشفة الفرع الأخير',
        'PRIMARY_BRANCH' => 'لا يمكن أرشفة الفرع الرئيسي',
        'ALREADY_ARCHIVED' => 'السجل مؤرشف بالفعل',
        'DOCTOR_NOT_IN_BRANCH' => 'الطبيب غير مرتبط بهذا الفرع',
        'ROOM_NOT_IN_BRANCH' => 'الغرفة غير تابعة لهذا الفرع',
        'OUTSIDE_WORKING_HOURS' => 'الموعد خارج ساعات عمل الفرع',
        'BRANCH_CLOSED' => 'الفرع مغلق في هذا اليوم',
        'BRANCH_HOLIDAY' => 'هذا اليوم عطلة رسمية للفرع',
        'OUTSIDE_DOCTOR_SCHEDULE' => 'الموعد خارج جدول عمل الطبيب',
        'APPOINTMENT_SPANS_DAYS' => 'لا يمكن أن يمتد الموعد بين يومين',
        'VISIT_SIGNED' => 'لا يمكن تعديل زيارة موقعة، استخدم التعديل (Amendment)',
        'VISIT_ALREADY_SIGNED' => 'الزيارة موقعة بالفعل',
        'VISIT_NOT_SIGNED' => 'يجب توقيع الزيارة أولاً',
        'VISIT_ALREADY_CLOSED' => 'الزيارة مغلقة بالفعل',
        'INVALID_TOOTH_CODE' => 'رقم السن غير صحيح',
        'INVALID_SURFACE_CODE' => 'سطح السن غير صحيح',
        'INVALID_CONDITION' => 'حالة السن غير صحيحة',
        'PLAN_LOCKED' => 'لا يمكن تعديل خطة علاج معتمدة',
        'PLAN_CANCELLED' => 'خطة العلاج ملغاة',
        'PLAN_NOT_APPROVED' => 'يجب اعتماد خطة العلاج أولاً',
        'PLAN_ALREADY_INVOICED' => 'تمت فوترة كل بنود الخطة المعتمدة',
        'ITEM_NOT_APPROVED' => 'لا يمكن تنفيذ بند غير معتمد',
        'INVOICE_NOT_DRAFT' => 'لا يمكن تعديل فاتورة صادرة',
        'INVOICE_ALREADY_VOID' => 'الفاتورة ملغاة بالفعل',
        'NEGATIVE_LINE_TOTAL' => 'إجمالي البند لا يمكن أن يكون سالباً',
        'PRESCRIPTION_ALREADY_CANCELLED' => 'الوصفة ملغاة بالفعل',
        'CASH_SESSION_CLOSED' => 'الصندوق مغلق',
        'PORTAL_ACCESS_DENIED' => 'لا يوجد حساب بوابة مريض مرتبط بهذا المستخدم',

    ];

    public static function render(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        $requestId = $request->attributes->get('request_id');
        $status = 500;
        $code = 'SERVER_ERROR';
        $details = null;
        $message = null;

        if ($e instanceof ValidationException) {
            $status = 422;
            $code = 'VALIDATION_ERROR';
            $details = $e->errors();
        } elseif ($e instanceof AuthenticationException) {
            $status = 401;
            $code = 'UNAUTHENTICATED';
        } elseif ($e instanceof ThrottleRequestsException) {
            $status = 429;
            $code = 'RATE_LIMITED';
        } elseif ($e instanceof ModelNotFoundException || $e instanceof NotFoundHttpException) {
            $status = 404;
            $code = 'NOT_FOUND';
        } elseif ($e instanceof QueryException) {
            [$status, $code] = match ($e->getCode()) {
                '23505' => [409, 'CONFLICT'],
                '23P01' => [409, 'APPOINTMENT_CONFLICT'],
                '23514' => [422, 'DATA_CONSTRAINT'],
                '23503' => [422, 'REFERENCE_ERROR'],
                default => [500, 'SERVER_ERROR'],
            };
        } elseif ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            $candidate = (string) $e->getMessage();
            $code = preg_match('/^[A-Z0-9_]+$/', $candidate) ? $candidate : match ($status) {
                401 => 'UNAUTHENTICATED',
                403 => 'PERMISSION_DENIED',
                404 => 'NOT_FOUND',
                405 => 'METHOD_NOT_ALLOWED',
                409 => 'CONFLICT',
                422 => 'VALIDATION_ERROR',
                429 => 'RATE_LIMITED',
                default => 'SERVER_ERROR',
            };
            if (! preg_match('/^[A-Z0-9_]+$/', $candidate) && $candidate !== '') {
                $message = $candidate;
            }
        }

        if ($status >= 500) {
            report($e);
        }

        return response()->json([
            'code' => $code,
            'message' => $message ?? (self::MESSAGES[$code] ?? self::MESSAGES['SERVER_ERROR']),
            'details' => $details,
            'request_id' => $requestId,
        ], $status);
    }
}
