<?php
declare(strict_types=1);
namespace LaciToko;

use LaciToko\Controllers\{AdminController, AuthController, CatalogController, OrderAdminController, ReportController, SalesController, SettingsController, ShopController, StockController};
use LaciToko\Middleware\{Authenticate, CustomerContext, JsonErrors, SessionCsrf};
use LaciToko\Services\{ActivityLog, AuthService, CatalogService, CouponService, CustomerService, ExportService, FinanceService, InventoryService, NotificationService, OrderService, PricingService, SaleService, SettingsService, UploadService};
use PDO;
use Slim\App as SlimApp;
use Slim\Factory\AppFactory;
use Slim\Routing\RouteCollectorProxy as Group;

final class App
{
    /** @param array{secure_cookie?:bool,app_key?:string,upload_dir?:string} $cfg */
    public static function build(PDO $db, array $cfg = []): SlimApp
    {
        $log = new ActivityLog($db);
        $auth = new AuthService($db);
        $inv = new InventoryService($db);
        $pricing = new PricingService($db);
        $sales = new SaleService($db, $inv, $pricing);
        $catalog = new CatalogService($db, $log, $inv);
        $notif = new NotificationService($db);
        $settings = new SettingsService($db);
        $uploads = new UploadService($cfg['upload_dir'] ?? dirname(__DIR__) . '/storage/uploads');
        $orders = new OrderService($db, $inv, $pricing, $sales, $notif, $cfg['app_key'] ?? '');
        $customers = new CustomerService($db);
        $coupons = new CouponService($db);
        $fin = new FinanceService($db);
        $c = ['auth' => new AuthController($auth, $log), 'cat' => new CatalogController($catalog),
            'sales' => new SalesController($sales, $log), 'rep' => new ReportController($fin, new ExportService($db, $fin)), 'adm' => new AdminController($auth, $coupons, $log, $db),
            'stock' => new StockController($inv, $log), 'shop' => new ShopController($catalog, $orders, $settings, $uploads, $customers, $coupons),
            'ord' => new OrderAdminController($orders, $notif, $uploads, $log), 'set' => new SettingsController($settings, $uploads, $db)];
        $need = static fn(?string $perm) => new Authenticate($auth, $perm);

        $app = AppFactory::create();
        $app->addBodyParsingMiddleware();
        $app->addRoutingMiddleware();
        $app->add(new CustomerContext($customers));
        $app->add(new SessionCsrf($cfg['secure_cookie'] ?? false));
        $app->add(new JsonErrors());

        $app->get('/api/health', fn($q, $r) => $c['auth']->health($r));
        $app->get('/api/csrf', [$c['auth'], 'csrf']);
        $app->post('/api/auth/login', [$c['auth'], 'login']);

        $app->get('/api/shop/products', [$c['shop'], 'products']);
        $app->get('/api/shop/categories', [$c['shop'], 'categories']);
        $app->get('/api/shop/settings', [$c['shop'], 'settings']);
        $app->post('/api/shop/quote', [$c['shop'], 'quote']);
        $app->post('/api/shop/orders', [$c['shop'], 'createOrder']);
        $app->get('/api/shop/orders/{code}', [$c['shop'], 'track']);
        $app->get('/api/shop/coupons', [$c['shop'], 'coupons']);
        $app->post('/api/shop/auth/register', [$c['shop'], 'register']);
        $app->post('/api/shop/auth/login', [$c['shop'], 'login']);
        $app->post('/api/shop/auth/logout', [$c['shop'], 'logout']);
        $app->get('/api/shop/me', [$c['shop'], 'me']);
        $app->get('/api/shop/addresses', [$c['shop'], 'addresses']);
        $app->post('/api/shop/addresses', [$c['shop'], 'addAddress']);
        $app->delete('/api/shop/addresses/{id:\d+}', [$c['shop'], 'deleteAddress']);
        $app->get('/api/shop/my-orders', [$c['shop'], 'myOrders']);
        $app->post('/api/shop/orders/{code}/cancel', [$c['shop'], 'cancelOrder']);
        $app->post('/api/shop/orders/{code}/proof', [$c['shop'], 'uploadProof']);

        $app->group('/api', function (Group $g) use ($c, $need): void {
            $g->get('/me', [$c['auth'], 'me'])->add($need(null));
            $g->post('/auth/logout', [$c['auth'], 'logout'])->add($need(null));
            $g->post('/auth/password', [$c['auth'], 'changePassword'])->add($need(null));

            $g->get('/pos/lookup', [$c['cat'], 'lookup'])->add($need('sale.create'));
            $g->get('/products', [$c['cat'], 'products'])->add($need('product.read'));
            $g->get('/products/{id:\d+}', [$c['cat'], 'product'])->add($need('product.read'));
            $g->post('/products', [$c['cat'], 'createProduct'])->add($need('product.write'));
            $g->patch('/products/{id:\d+}', [$c['cat'], 'updateProduct'])->add($need('product.write'));
            $g->post('/products/{id:\d+}/cost', [$c['cat'], 'setCost'])->add($need('product.write'));
            $g->put('/products/{id:\d+}/units', [$c['cat'], 'upsertUnit'])->add($need('product.write'));
            $g->delete('/units/{id:\d+}', [$c['cat'], 'deactivateUnit'])->add($need('product.write'));
            $g->put('/units/{id:\d+}/price-rules', [$c['cat'], 'priceRule'])->add($need('product.write'));
            $g->delete('/units/{id:\d+}/price-rules', [$c['cat'], 'deletePriceRule'])->add($need('product.write'));
            $g->post('/products/bulk/delete', [$c['cat'], 'bulkDelete'])->add($need('product.delete'));
            $g->post('/products/bulk/active', [$c['cat'], 'bulkActive'])->add($need('product.write'));
            $g->post('/products/bulk/category', [$c['cat'], 'bulkCategory'])->add($need('product.write'));

            $g->get('/categories', [$c['cat'], 'categories'])->add($need('product.read'));
            $g->post('/categories', [$c['cat'], 'createCategory'])->add($need('category.manage'));
            $g->patch('/categories/{id:\d+}', [$c['cat'], 'renameCategory'])->add($need('category.manage'));
            $g->delete('/categories/{id:\d+}', [$c['cat'], 'deleteCategory'])->add($need('category.manage'));
            $g->get('/suppliers', [$c['cat'], 'suppliers'])->add($need('purchase.manage'));
            $g->post('/suppliers', [$c['cat'], 'createSupplier'])->add($need('purchase.manage'));
            $g->delete('/suppliers/{id:\d+}', [$c['cat'], 'archiveSupplier'])->add($need('purchase.manage'));

            $g->get('/sales', [$c['sales'], 'list'])->add($need('report.view'));
            $g->get('/sales/{id:\d+}', [$c['sales'], 'get'])->add($need('report.view'));
            $g->get('/sales/{id:\d+}/receipt', [$c['sales'], 'receipt'])->add($need('sale.create'));
            $g->get('/purchases', [$c['stock'], 'purchases'])->add($need('purchase.manage'));
            $g->get('/users', [$c['adm'], 'users'])->add($need('user.manage'));
            $g->post('/users', [$c['adm'], 'createUser'])->add($need('user.manage'));
            $g->patch('/users/{id:\d+}', [$c['adm'], 'updateUser'])->add($need('user.manage'));
            $g->get('/activity', [$c['adm'], 'activity'])->add($need('log.view'));
            $g->get('/coupons', [$c['adm'], 'coupons'])->add($need('coupon.manage'));
            $g->post('/coupons', [$c['adm'], 'createCoupon'])->add($need('coupon.manage'));
            $g->patch('/coupons/{id:\d+}', [$c['adm'], 'toggleCoupon'])->add($need('coupon.manage'));
            $g->get('/reports/export/{type}', [$c['rep'], 'export'])->add($need('report.export'));
            $g->post('/sales', [$c['sales'], 'checkout'])->add($need('sale.create'));
            $g->post('/sales/{id:\d+}/void', [$c['sales'], 'void'])->add($need('sale.void'));
            $g->post('/sales/{id:\d+}/returns', [$c['sales'], 'returnItems'])->add($need('sale.return'));

            $g->post('/stock/adjust', [$c['stock'], 'adjust'])->add($need('stock.manage'));
            $g->get('/stock/movements', [$c['stock'], 'movements'])->add($need('stock.manage'));
            $g->post('/purchases', [$c['stock'], 'purchase'])->add($need('purchase.manage'));

            $g->get('/orders', [$c['ord'], 'list'])->add($need('order.manage'));
            $g->get('/orders/{id:\d+}', [$c['ord'], 'get'])->add($need('order.manage'));
            $g->post('/orders/{id:\d+}/verify', [$c['ord'], 'verify'])->add($need('payment.verify'));
            $g->post('/orders/{id:\d+}/status', [$c['ord'], 'status'])->add($need('order.manage'));
            $g->post('/orders/{id:\d+}/cancel', [$c['ord'], 'cancel'])->add($need('order.manage'));
            $g->get('/proofs/{id:\d+}', [$c['ord'], 'proof'])->add($need('payment.verify'));
            $g->get('/notifications', [$c['ord'], 'notifications'])->add($need('order.manage'));
            $g->get('/notifications/unread-count', [$c['ord'], 'unreadCount'])->add($need('order.manage'));
            $g->post('/notifications/read-all', [$c['ord'], 'markAllRead'])->add($need('order.manage'));
            $g->post('/notifications/{id:\d+}/read', [$c['ord'], 'markRead'])->add($need('order.manage'));

            $g->put('/settings', [$c['set'], 'update'])->add($need('settings.manage'));
            $g->post('/shipping-zones', [$c['set'], 'saveZone'])->add($need('settings.manage'));
            $g->put('/shipping-zones/{id:\d+}', [$c['set'], 'saveZone'])->add($need('settings.manage'));
            $g->post('/uploads/store/{kind}', [$c['set'], 'uploadStoreImage'])->add($need('settings.manage'));
            $g->post('/uploads/products/{id:\d+}', [$c['set'], 'uploadProductImage'])->add($need('product.write'));

            $g->get('/dashboard', [$c['rep'], 'dashboard'])->add($need('dashboard.view'));
            $g->get('/reports/summary', [$c['rep'], 'summary'])->add($need('report.view'));
            $g->get('/reports/products', [$c['rep'], 'products'])->add($need('report.view'));
            $g->get('/expenses', [$c['rep'], 'expenses'])->add($need('expense.manage'));
            $g->get('/expense-categories', [$c['rep'], 'expenseCategories'])->add($need('expense.manage'));
            $g->post('/expense-categories', [$c['rep'], 'addExpenseCategory'])->add($need('expense.manage'));
            $g->get('/shipping-zones', [$c['set'], 'zones'])->add($need('settings.manage'));
            $g->post('/expenses', [$c['rep'], 'addExpense'])->add($need('expense.manage'));
            $g->delete('/expenses/{id:\d+}', [$c['rep'], 'deleteExpense'])->add($need('expense.manage'));
        });
        return $app;
    }
}
