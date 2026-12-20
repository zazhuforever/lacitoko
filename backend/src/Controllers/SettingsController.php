<?php
declare(strict_types=1);
namespace LaciToko\Controllers;

use LaciToko\Services\{SettingsService, UploadService};
use PDO;
use Psr\Http\Message\{ResponseInterface as Res, ServerRequestInterface as Req};

final class SettingsController extends BaseController
{
    public function __construct(private SettingsService $settings, private UploadService $uploads, private PDO $db) {}

    public function update(Req $req, Res $res): Res
    {
        $this->settings->set($this->body($req));
        return $this->json($res, ['ok' => true]);
    }

    public function zones(Req $req, Res $res): Res
    {
        return $this->json($res, $this->settings->allZones());
    }

    public function saveZone(Req $req, Res $res, array $a = []): Res
    {
        return $this->json($res, ['id' => $this->settings->saveZone(isset($a['id']) ? (int)$a['id'] : null, $this->body($req))], isset($a['id']) ? 200 : 201);
    }

    /** Unggah gambar publik (QRIS, logo, banner). @param array{kind:string} $a */
    public function uploadStoreImage(Req $req, Res $res, array $a): Res
    {
        $key = ['qris' => 'qris_image', 'logo' => 'store_logo', 'banner' => 'store_banner'][$a['kind']] ?? throw new \DomainException('Jenis gambar tidak ditemukan');
        $saved = $this->uploads->saveImage($req->getUploadedFiles()['file'] ?? null, 'public/store');
        $this->settings->set([$key => $saved['path']]);
        return $this->json($res, ['path' => $saved['path']]);
    }

    /** @param array{id:string} $a */
    public function uploadProductImage(Req $req, Res $res, array $a): Res
    {
        $saved = $this->uploads->saveImage($req->getUploadedFiles()['file'] ?? null, 'public/products');
        $this->db->prepare('UPDATE products SET image_path=? WHERE id=?')->execute([$saved['path'], (int)$a['id']]);
        return $this->json($res, ['path' => $saved['path']]);
    }
}
