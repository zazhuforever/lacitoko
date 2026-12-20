<?php
declare(strict_types=1);
namespace LaciToko\Controllers;

use LaciToko\Services\{CatalogService, CouponService, CustomerService, ActivityLog, OrderService, SettingsService, UploadService};
use Psr\Http\Message\{ResponseInterface as Res, ServerRequestInterface as Req};

/** Endpoint publik toko online (tanpa login). CSRF tetap berlaku untuk POST. */
final class ShopController extends BaseController
{
    public function __construct(private CatalogService $cat, private OrderService $orders, private SettingsService $settings, private UploadService $uploads,
                                private CustomerService $customers, private CouponService $coupons) {}

    public function products(Req $req, Res $res): Res
    {
        return $this->json($res, $this->cat->shopProducts($req->getQueryParams()));
    }

    public function categories(Req $req, Res $res): Res
    {
        return $this->json($res, array_map(fn($c) => ['id' => (int)$c['id'], 'name' => $c['name']], $this->cat->listCategories()));
    }

    public function settings(Req $req, Res $res): Res
    {
        return $this->json($res, $this->settings->publicSettings());
    }

    public function quote(Req $req, Res $res): Res
    {
        $b = $this->body($req);
        $in = array_intersect_key($b, array_flip(['shipping_zone_id', 'coupon_code']));
        $in['items'] = array_map(fn($i) => ['product_id' => (int)($i['product_id'] ?? 0), 'unit_id' => (int)($i['unit_id'] ?? 0), 'qty' => (string)($i['qty'] ?? '')], (array)($b['items'] ?? []));
        if ($req->getAttribute('customer_id')) { $in['customer_id'] = (int)$req->getAttribute('customer_id'); }
        return $this->json($res, $this->orders->quote($in));
    }

    public function createOrder(Req $req, Res $res): Res
    {
        $b = $this->body($req);
        $in = array_intersect_key($b, array_flip(['idempotency_key', 'payment_method', 'recipient_name', 'recipient_phone', 'address', 'latitude',
            'longitude', 'note', 'shipping_zone_id', 'coupon_code']));
        $in['items'] = array_map(fn($i) => ['product_id' => (int)($i['product_id'] ?? 0), 'unit_id' => (int)($i['unit_id'] ?? 0), 'qty' => (string)($i['qty'] ?? '')], (array)($b['items'] ?? []));
        $uid = $req->getAttribute('customer_id');
        if ($uid) { $in['customer_id'] = (int)$uid; }
        $o = $this->orders->create($in);
        return $this->json($res, $o, 201);
    }

    /** @param array{code:string} $a */
    public function track(Req $req, Res $res, array $a): Res
    {
        return $this->json($res, $this->orders->track($a['code'], $req->getHeaderLine('X-Tracking-Token')));
    }

    /** @param array{code:string} $a */
    public function uploadProof(Req $req, Res $res, array $a): Res
    {
        $token = $req->getHeaderLine('X-Tracking-Token');
        $this->orders->track($a['code'], $token); // validasi kepemilikan sebelum menyimpan file
        $saved = $this->uploads->saveImage($req->getUploadedFiles()['file'] ?? null, 'private/proofs');
        $this->orders->uploadProof($a['code'], $token, $saved['path'], $saved['mime']);
        return $this->json($res, ['ok' => true]);
    }

    private function cid(Req $req): int
    {
        return (int)$req->getAttribute('customer_id') ?: throw new \Slim\Exception\HttpException($req, 'Silakan login sebagai pelanggan', 401);
    }

    public function register(Req $req, Res $res): Res
    {
        $b = $this->body($req);
        $id = $this->customers->register((string)($b['name'] ?? ''), (string)($b['email'] ?? ''), $b['phone'] ?? null, (string)($b['password'] ?? ''));
        return $this->json($res, ['id' => $id], 201);
    }

    public function login(Req $req, Res $res): Res
    {
        $b = $this->body($req);
        $c = $this->customers->login((string)($b['email'] ?? ''), (string)($b['password'] ?? ''), (string)($req->getServerParams()['REMOTE_ADDR'] ?? '0.0.0.0'));
        session_regenerate_id(true);
        $_SESSION['cid'] = (int)$c['id'];
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
        return $this->json($res, ['customer' => $c, 'csrf' => $_SESSION['csrf']]);
    }

    public function logout(Req $req, Res $res): Res
    {
        unset($_SESSION['cid']);
        return $this->json($res, ['ok' => true]);
    }

    public function me(Req $req, Res $res): Res
    {
        return $this->json($res, $this->customers->find($this->cid($req)));
    }

    public function addresses(Req $req, Res $res): Res
    {
        return $this->json($res, $this->customers->addresses($this->cid($req)));
    }

    public function addAddress(Req $req, Res $res): Res
    {
        return $this->json($res, ['id' => $this->customers->addAddress($this->cid($req), $this->body($req))], 201);
    }

    /** @param array{id:string} $a */
    public function deleteAddress(Req $req, Res $res, array $a): Res
    {
        $this->customers->deleteAddress($this->cid($req), (int)$a['id']);
        return $this->json($res, ['ok' => true]);
    }

    public function myOrders(Req $req, Res $res): Res
    {
        return $this->json($res, $this->orders->forCustomer($this->cid($req)));
    }

    public function coupons(Req $req, Res $res): Res
    {
        return $this->json($res, $this->coupons->availableFor($req->getAttribute('customer_id') ? (int)$req->getAttribute('customer_id') : null));
    }

    /** @param array{code:string} $a */
    public function cancelOrder(Req $req, Res $res, array $a): Res
    {
        $this->orders->cancelByCustomer($a['code'], $req->getHeaderLine('X-Tracking-Token'));
        return $this->json($res, ['ok' => true]);
    }
}
