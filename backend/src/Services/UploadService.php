<?php
declare(strict_types=1);
namespace LaciToko\Services;

use InvalidArgumentException;
use Psr\Http\Message\UploadedFileInterface;

/** Validasi ketat gambar unggahan: ukuran, MIME asli (finfo), isi gambar valid, nama acak. */
/** Kegagalan penyimpanan di server (izin folder, disk penuh, dsb.). */
class StorageException extends \RuntimeException {}

final class UploadService
{
    private const MAX_BYTES = 5 * 1024 * 1024;
    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public function __construct(private string $baseDir) {}

    /** @return array{path:string,mime:string} path relatif terhadap baseDir */
    public function saveImage(?UploadedFileInterface $f, string $subdir): array
    {
        if ($f === null || $f->getError() !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('Unggahan gagal atau tidak ada file');
        }
        if ((int)$f->getSize() > self::MAX_BYTES) {
            throw new InvalidArgumentException('Ukuran file maksimal 5 MB');
        }
        $tmp = (string)$f->getStream()->getMetadata('uri');
        $mime = (string)(new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if (!isset(self::TYPES[$mime]) || @getimagesize($tmp) === false) {
            throw new InvalidArgumentException('File harus berupa gambar JPG, PNG, atau WebP yang valid');
        }
        $base = rtrim($this->baseDir, '/');
        $dir = $base . '/' . $subdir;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new StorageException("Folder unggahan tidak dapat dibuat: $dir");
        }
        // Folder publik harus bisa dilintasi Nginx (user berbeda dari PHP); file privat tetap tertutup.
        $open = str_starts_with($subdir, 'public');
        foreach (explode('/', trim($subdir, '/')) as $i => $_) {
            $part = $base . '/' . implode('/', array_slice(explode('/', trim($subdir, '/')), 0, $i + 1));
            @chmod($part, $open ? 0755 : 0750);
        }
        if (!is_writable($dir)) {
            throw new StorageException("Folder unggahan tidak dapat ditulis oleh PHP: $dir");
        }
        $name = bin2hex(random_bytes(16)) . '.' . self::TYPES[$mime];
        try {
            $f->moveTo("$dir/$name");
        } catch (\Throwable $e) {
            throw new StorageException('Gagal menyimpan file: ' . $e->getMessage(), 0, $e);
        }
        @chmod("$dir/$name", $open ? 0644 : 0640);
        return ['path' => "$subdir/$name", 'mime' => $mime];
    }

    public function absolute(string $relative): string
    {
        $p = realpath(rtrim($this->baseDir, '/') . '/' . $relative);
        $root = realpath($this->baseDir);
        if ($p === false || $root === false || !str_starts_with($p, $root . DIRECTORY_SEPARATOR)) {
            throw new \DomainException('File tidak ditemukan');
        }
        return $p;
    }
}
