<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\ProjectDocument;
use InvalidArgumentException;

/**
 * Secure document uploads.
 *
 * - Allow-listed extensions only; executable types (php, html, js, exe, sh…)
 *   are never accepted.
 * - The real MIME type is sniffed from file contents with finfo and must
 *   match the extension, so a renamed script cannot pass as an image.
 * - Files are stored under a random name in storage/documents, which is
 *   outside public/ and never web-accessible directly; downloads go through
 *   a permission-checked controller with Content-Disposition: attachment.
 */
final class DocumentService
{
    public const MAX_BYTES = 10 * 1024 * 1024; // 10 MB

    /** extension => accepted sniffed MIME types */
    public const ALLOWED = [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'gif' => ['image/gif'],
        'webp' => ['image/webp'],
        'pdf' => ['application/pdf'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'xls' => ['application/vnd.ms-excel', 'application/x-ole-storage'],
        'csv' => ['text/plain', 'text/csv'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'doc' => ['application/msword', 'application/x-ole-storage'],
        'txt' => ['text/plain'],
        'dwg' => ['image/vnd.dwg', 'application/acad', 'application/octet-stream'],
    ];

    public function __construct(private ProjectDocument $documents, private string $storageDir)
    {
    }

    public static function storageDir(): string
    {
        return dirname(__DIR__, 2) . '/storage/documents';
    }

    /**
     * Validate an uploaded-file array ($_FILES entry) and return normalized
     * metadata. Throws InvalidArgumentException with an Arabic message.
     *
     * @param array<string,mixed> $file
     * @return array{tmp_name:string,original_name:string,extension:string,mime_type:string,size_bytes:int}
     */
    public function validate(array $file): array
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            throw new InvalidArgumentException('اختر ملفاً لرفعه أولاً.');
        }
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new InvalidArgumentException('حجم الملف أكبر من الحد المسموح في إعدادات الخادم.');
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('تعذر رفع الملف. حاول مرة أخرى.');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_file($tmp)) {
            throw new InvalidArgumentException('تعذر قراءة الملف المرفوع.');
        }
        $size = (int) filesize($tmp);
        if ($size <= 0) {
            throw new InvalidArgumentException('الملف فارغ.');
        }
        if ($size > self::MAX_BYTES) {
            throw new InvalidArgumentException('حجم الملف يتجاوز الحد الأقصى (10 ميغابايت).');
        }
        $original = basename((string) ($file['name'] ?? 'file'));
        $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        if (!isset(self::ALLOWED[$extension])) {
            throw new InvalidArgumentException('نوع الملف غير مسموح. الأنواع المقبولة: صور، PDF، Excel، Word، نصي، DWG.');
        }
        $mime = self::sniffMime($tmp);
        if (!in_array($mime, self::ALLOWED[$extension], true)) {
            throw new InvalidArgumentException('محتوى الملف لا يطابق امتداده، لذلك رُفض الرفع.');
        }
        // Extra content guard: office zip containers must really be zip files,
        // and images must decode as images.
        if (in_array($extension, ['xlsx', 'docx'], true) && !self::isZip($tmp)) {
            throw new InvalidArgumentException('الملف ليس ملف Office صالحاً.');
        }
        if ($extension === 'csv') {
            // A CSV cell starting with = + - @ can execute as a formula when
            // the downloaded file is opened in Excel (CSV injection).
            $head = (string) file_get_contents($tmp, false, null, 0, 65536);
            if (preg_match('/(^|\r?\n)[ \t]*[=+\-@][A-Za-z(]/', $head) === 1) {
                throw new InvalidArgumentException('ملف CSV يحتوي خلايا تبدأ بصيغ تنفيذية، لذلك رُفض الرفع.');
            }
        }
        if (in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true) && @getimagesize($tmp) === false) {
            throw new InvalidArgumentException('الملف ليس صورة صالحة.');
        }

        return [
            'tmp_name' => $tmp,
            'original_name' => mb_substr($original, 0, 255),
            'extension' => $extension,
            'mime_type' => $mime,
            'size_bytes' => $size,
        ];
    }

    /**
     * Validate, store under a random name and record in the database.
     * Returns the new document id.
     *
     * @param array<string,mixed> $file $_FILES entry
     */
    public function store(int $projectId, int $userId, string $category, string $title, ?string $notes, array $file): int
    {
        $meta = $this->validate($file);
        if (!isset(ProjectDocument::CATEGORIES[$category])) {
            $category = 'document';
        }
        $title = trim($title);
        if ($title === '') {
            $title = pathinfo($meta['original_name'], PATHINFO_FILENAME);
        }
        if (!is_dir($this->storageDir) && !mkdir($this->storageDir, 0775, true) && !is_dir($this->storageDir)) {
            throw new InvalidArgumentException('تعذر تجهيز مجلد المستندات على الخادم.');
        }
        $storedName = bin2hex(random_bytes(16)) . '.' . $meta['extension'];
        $destination = $this->storageDir . '/' . $storedName;
        $moved = is_uploaded_file($meta['tmp_name'])
            ? move_uploaded_file($meta['tmp_name'], $destination)
            : copy($meta['tmp_name'], $destination);
        if (!$moved) {
            throw new InvalidArgumentException('تعذر حفظ الملف على الخادم.');
        }
        @chmod($destination, 0640);
        try {
            return $this->documents->create([
                'project_id' => $projectId,
                'uploaded_by' => $userId,
                'category' => $category,
                'title' => mb_substr($title, 0, 190),
                'original_name' => $meta['original_name'],
                'stored_name' => $storedName,
                'extension' => $meta['extension'],
                'mime_type' => $meta['mime_type'],
                'size_bytes' => $meta['size_bytes'],
                'sha256' => (string) hash_file('sha256', $destination),
                'notes' => $notes !== null && trim($notes) !== '' ? mb_substr(trim($notes), 0, 500) : null,
            ]);
        } catch (\Throwable $e) {
            @unlink($destination);
            throw $e;
        }
    }

    /** Absolute path for a stored document, guarded against traversal. */
    public function pathFor(array $document): ?string
    {
        $stored = basename((string) ($document['stored_name'] ?? ''));
        if ($stored === '' || $stored !== (string) $document['stored_name']) {
            return null;
        }
        $path = $this->storageDir . '/' . $stored;
        return is_file($path) ? $path : null;
    }

    public function delete(array $document): void
    {
        $path = $this->pathFor($document);
        $this->documents->delete((int) $document['id']);
        if ($path !== null) {
            @unlink($path);
        }
    }

    public static function sniffMime(string $path): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($path);
        return is_string($mime) && $mime !== '' ? $mime : 'application/octet-stream';
    }

    private static function isZip(string $path): bool
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }
        $magic = (string) fread($handle, 4);
        fclose($handle);
        return str_starts_with($magic, "PK\x03\x04") || str_starts_with($magic, "PK\x05\x06");
    }

    public static function humanSize(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' بايت';
        }
        if ($bytes < 1024 * 1024) {
            return number_format($bytes / 1024, 1) . ' كيلوبايت';
        }
        return number_format($bytes / (1024 * 1024), 2) . ' ميغابايت';
    }
}
