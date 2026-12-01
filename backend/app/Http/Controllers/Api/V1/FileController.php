<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\FileObject;
use App\Models\LabCase;
use App\Models\LabCaseFile;
use App\Models\Patient;
use App\Models\PatientFile;
use App\Services\EntitlementsService;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FileController extends ApiController
{
    public function __construct(private readonly EntitlementsService $entitlements)
    {
    }

    public function patientFiles(Patient $patient): JsonResponse
    {
        $files = $patient->files()->with('fileObject', 'uploadedBy:id,name')->orderByDesc('created_at')->get()
            ->map(fn (PatientFile $file) => [
                'id' => $file->id,
                'category' => $file->category,
                'description' => $file->description,
                'visible_to_patient' => $file->visible_to_patient,
                'uploaded_by' => $file->uploadedBy?->only(['id', 'name']),
                'created_at' => $file->created_at,
                'file' => [
                    'id' => $file->fileObject?->id,
                    'name' => $file->fileObject?->original_name,
                    'mime_type' => $file->fileObject?->mime_type,
                    'size_bytes' => $file->fileObject?->size_bytes,
                ],
            ]);

        return $this->ok($files);
    }

    public function upload(Request $request, Patient $patient): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx'],
            'category' => ['required', 'string', 'max:64'],
            'description' => ['nullable', 'string', 'max:255'],
            'visit_id' => ['nullable', 'uuid'],
            'visible_to_patient' => ['sometimes', 'boolean'],
        ]);

        $upload = $request->file('file');
        $sizeMb = $upload->getSize() / 1024 / 1024;
        $this->entitlements->assertStorageAvailable($this->tenantId(), $sizeMb);

        $tenantId = $this->tenantId();
        $path = $upload->storeAs(
            "tenants/{$tenantId}/patients/{$patient->id}",
            (string) Str::uuid().'.'.$upload->getClientOriginalExtension(),
            'local',
        );

        $fileObject = FileObject::query()->create([
            'tenant_id' => $tenantId,
            'storage_disk' => 'local',
            'storage_key' => $path,
            'original_name' => $upload->getClientOriginalName(),
            'mime_type' => $upload->getClientMimeType(),
            'size_bytes' => $upload->getSize(),
            'checksum_sha256' => hash_file('sha256', $upload->getRealPath()),
            'uploaded_by' => $this->ctx()->userId(),
            'is_private' => true,
        ]);

        $patientFile = PatientFile::query()->create([
            'tenant_id' => $tenantId,
            'patient_id' => $patient->id,
            'visit_id' => $data['visit_id'] ?? null,
            'category' => $data['category'],
            'file_object_id' => $fileObject->id,
            'description' => $data['description'] ?? null,
            'visible_to_patient' => (bool) ($data['visible_to_patient'] ?? false),
            'uploaded_by' => $this->ctx()->userId(),
        ]);

        AuditLogger::log('patient.file_uploaded', $patient, [
            'file_id' => $fileObject->id,
            'category' => $data['category'],
            'size_bytes' => $fileObject->size_bytes,
        ]);

        return $this->created([
            'patient_file' => $patientFile->load('fileObject'),
            'file' => $fileObject,
        ]);
    }

    public function destroy(PatientFile $patientFile): JsonResponse
    {
        $fileObject = $patientFile->fileObject;

        if ($fileObject) {
            Storage::disk($fileObject->storage_disk)->delete($fileObject->storage_key);
            $fileObject->delete();
        }

        $patientFile->delete();
        AuditLogger::log('patient.file_deleted', null, ['patient_file_id' => $patientFile->id]);

        return $this->ok(['message' => 'تم حذف الملف']);
    }

    public function download(FileObject $fileObject)
    {
        $this->assertPatientFileInTenant($fileObject);

        return $this->streamFile($fileObject);
    }

    public function temporaryUrl(FileObject $fileObject): JsonResponse
    {
        $this->assertPatientFileInTenant($fileObject);

        $url = URL::temporarySignedRoute('files.signed', now()->addMinutes(5), ['fileObject' => $fileObject->id]);

        AuditLogger::log('file.temporary_url_issued', $fileObject, ['expires_in_minutes' => 5]);

        return $this->ok(['url' => $url, 'expires_at' => now()->addMinutes(5)->toIso8601String()]);
    }

    public function signedDownload(FileObject $fileObject)
    {
        return $this->streamFile($fileObject);
    }

    public function labFiles(LabCase $labCase): JsonResponse
    {
        $this->ctx()->assertBranch($labCase->branch_id);

        $files = LabCaseFile::query()
            ->where('lab_case_id', $labCase->id)
            ->with(['fileObject', 'uploadedBy:id,name'])
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (LabCaseFile $file) => [
                'id' => $file->id,
                'category' => $file->category,
                'description' => $file->description,
                'uploaded_by' => $file->uploadedBy?->only(['id', 'name']),
                'created_at' => $file->created_at,
                'file' => [
                    'id' => $file->fileObject?->id,
                    'name' => $file->fileObject?->original_name,
                    'mime_type' => $file->fileObject?->mime_type,
                    'size_bytes' => $file->fileObject?->size_bytes,
                ],
            ]);

        return $this->ok($files);
    }

    public function uploadLabFile(Request $request, LabCase $labCase): JsonResponse
    {
        $this->ctx()->assertBranch($labCase->branch_id);
        $data = $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp,stl,ply,zip,doc,docx'],
            'category' => ['nullable', 'string', 'max:64'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $upload = $request->file('file');
        $this->entitlements->assertStorageAvailable($this->tenantId(), $upload->getSize() / 1024 / 1024);
        $tenantId = $this->tenantId();
        $path = $upload->storeAs(
            "tenants/{$tenantId}/lab-cases/{$labCase->id}",
            (string) Str::uuid().'.'.$upload->getClientOriginalExtension(),
            'local',
        );

        $fileObject = FileObject::query()->create([
            'tenant_id' => $tenantId,
            'storage_disk' => 'local',
            'storage_key' => $path,
            'original_name' => $upload->getClientOriginalName(),
            'mime_type' => $upload->getClientMimeType(),
            'size_bytes' => $upload->getSize(),
            'checksum_sha256' => hash_file('sha256', $upload->getRealPath()),
            'uploaded_by' => $this->ctx()->userId(),
            'is_private' => true,
        ]);

        $labFile = LabCaseFile::query()->create([
            'tenant_id' => $tenantId,
            'lab_case_id' => $labCase->id,
            'file_object_id' => $fileObject->id,
            'category' => $data['category'] ?? 'attachment',
            'description' => $data['description'] ?? null,
            'uploaded_by' => $this->ctx()->userId(),
        ]);

        AuditLogger::log('lab_case.file_uploaded', $labCase, ['file_id' => $fileObject->id]);

        return $this->created($labFile->load('fileObject'));
    }

    public function destroyLabFile(LabCaseFile $labCaseFile): JsonResponse
    {
        $fileObject = $labCaseFile->fileObject;
        if ($fileObject) {
            Storage::disk($fileObject->storage_disk)->delete($fileObject->storage_key);
            $fileObject->delete();
        }
        $labCaseFile->delete();
        AuditLogger::log('lab_case.file_deleted', null, ['lab_case_file_id' => $labCaseFile->id]);

        return $this->ok(['message' => 'تم حذف المرفق']);
    }

    private function assertPatientFileInTenant(FileObject $fileObject): void
    {
        $patientFile = PatientFile::query()->where('file_object_id', $fileObject->id)->exists();
        $labFile = LabCaseFile::query()->where('file_object_id', $fileObject->id)->exists();
        abort_unless($patientFile || $labFile, 404);
    }

    private function streamFile(FileObject $fileObject)
    {
        $disk = Storage::disk($fileObject->storage_disk);
        abort_unless($disk->exists($fileObject->storage_key), 404);

        return $disk->download($fileObject->storage_key, $fileObject->original_name, [
            'Content-Type' => $fileObject->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
