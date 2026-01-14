<?php
// index.php
// Aplikasi Toko Sembako Tanpa Database
// Fitur: Bootstrap UI, admin, CRUD produk, keranjang, checkout, export CSV, printable invoice

session_start();

// ---- Konfigurasi ----
define('PRODUCTS_FILE', __DIR__ . '/products.json');
define('ORDERS_FILE', __DIR__ . '/orders.json');
define('ADMIN_PASS', 'admin123'); // ganti sesuai kebutuhan
// ---------------------

function read_json($path) {
    if (!file_exists($path)) return [];
    $s = @file_get_contents($path);
    if ($s === false) return [];
    $j = json_decode($s, true);
    return is_array($j) ? $j : [];
}

function write_json_atomic($path, $data) {
    $tmp = tempnam(sys_get_temp_dir(), 'tmp');
    file_put_contents($tmp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    rename($tmp, $path);
}

// Pastikan file ada
if (!file_exists(PRODUCTS_FILE)) file_put_contents(PRODUCTS_FILE, json_encode([
    ['id'=>1,'name'=>'Beras 5kg','price'=>60000,'stock'=>10,'desc'=>'Beras berkualitas'],
    ['id'=>2,'name'=>'Gula Pasir 1kg','price'=>15000,'stock'=>20,'desc'=>'Gula putih'],
    ['id'=>3,'name'=>'Minyak Goreng 2L','price'=>28000,'stock'=>15,'desc'=>'Minyak goreng']
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
if (!file_exists(ORDERS_FILE)) file_put_contents(ORDERS_FILE, json_encode([], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

// Load data
$products = read_json(PRODUCTS_FILE);
$orders = read_json(ORDERS_FILE);

// Admin login
if (isset($_POST['action']) && $_POST['action'] === 'admin_login') {
    $pw = $_POST['password'] ?? '';
    if ($pw === ADMIN_PASS) {
        $_SESSION['is_admin'] = true;
    } else {
        $_SESSION['flash_error'] = 'Password admin salah.';
    }
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
    exit;
}
if (isset($_GET['action']) && $_GET['action'] === 'admin_logout') {
    $_SESSION['is_admin'] = false;
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
    exit;
}

// Helpers
function rupiah($n){ return 'Rp ' . number_format($n,0,',','.'); }
function find_product_by_id(&$products, $id){
    foreach ($products as $k => $p) if ($p['id'] == $id) return [$k, $p];
    return [null, null];
}

// Admin: tambah produk
if (isset($_POST['action']) && $_POST['action'] === 'add_product' && !empty($_SESSION['is_admin'])) {
    $name = trim($_POST['name'] ?? '');
    $price = intval($_POST['price'] ?? 0);
    $stock = intval($_POST['stock'] ?? 0);
    $desc = trim($_POST['desc'] ?? '');
    if ($name !== '' && $price > 0) {
        $products = read_json(PRODUCTS_FILE);
        $ids = array_column($products,'id');
        $next = $ids ? max($ids)+1 : 1;
        $products[] = ['id'=>$next,'name'=>$name,'price'=>$price,'stock'=>$stock,'desc'=>$desc];
        write_json_atomic(PRODUCTS_FILE, $products);
        $_SESSION['flash_ok'] = 'Produk ditambahkan.';
    } else {
        $_SESSION['flash_error'] = 'Nama dan harga wajib diisi.';
    }
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '#admin');
    exit;
}

// Admin: edit produk
if (isset($_POST['action']) && $_POST['action'] === 'edit_product' && !empty($_SESSION['is_admin'])) {
    $id = intval($_POST['id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $price = intval($_POST['price'] ?? 0);
    $stock = intval($_POST['stock'] ?? 0);
    $desc = trim($_POST['desc'] ?? '');
    $products = read_json(PRODUCTS_FILE);
    foreach ($products as &$p) {
        if ($p['id'] == $id) {
            $p['name'] = $name;
            $p['price'] = $price;
            $p['stock'] = $stock;
            $p['desc'] = $desc;
        }
    }
    write_json_atomic(PRODUCTS_FILE, $products);
    $_SESSION['flash_ok'] = 'Produk disimpan.';
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '#admin');
    exit;
}

// Admin: delete product
if (isset($_GET['action']) && $_GET['action'] === 'delete_product' && !empty($_SESSION['is_admin'])) {
    $id = intval($_GET['id'] ?? 0);
    $products = read_json(PRODUCTS_FILE);
    $products = array_values(array_filter($products, function($p) use ($id){ return $p['id'] != $id; }));
    write_json_atomic(PRODUCTS_FILE, $products);
    $_SESSION['flash_ok'] = 'Produk dihapus.';
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '#admin');
    exit;
}

// Inisialisasi keranjang session
if (!isset($_SESSION['cart'])) $_SESSION['cart'] = [];

// Tambah ke keranjang
if (isset($_POST['action']) && $_POST['action'] === 'add_to_cart') {
    $id = intval($_POST['product_id'] ?? 0);
    $qty = max(1, intval($_POST['qty'] ?? 1));
    if (!isset($_SESSION['cart'][$id])) $_SESSION['cart'][$id] = 0;
    $_SESSION['cart'][$id] += $qty;
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . (isset($_GET['return']) ? '#'.$_GET['return'] : ''));
    exit;
}

// Update keranjang
if (isset($_POST['action']) && $_POST['action'] === 'update_cart') {
    $qtys = $_POST['qty'] ?? [];
    foreach ($qtys as $id => $q) {
        $id = intval($id); $q = intval($q);
        if ($q <= 0) unset($_SESSION['cart'][$id]); else $_SESSION['cart'][$id] = $q;
    }
    $_SESSION['flash_ok'] = 'Keranjang diperbarui.';
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '#cart');
    exit;
}

// Clear cart
if (isset($_GET['action']) && $_GET['action'] === 'clear_cart') {
    $_SESSION['cart'] = [];
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '#cart');
    exit;
}

// Checkout
if (isset($_POST['action']) && $_POST['action'] === 'checkout') {
    $customer = trim($_POST['customer'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $cart = $_SESSION['cart'] ?? [];
    if (empty($cart)) {
        $_SESSION['flash_error'] = 'Keranjang kosong.';
        header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '#cart');
        exit;
    }
    // prepare items
    $products = read_json(PRODUCTS_FILE);
    $productMap = [];
    foreach ($products as $p) $productMap[$p['id']] = $p;
    $items = [];
    $total = 0;
    foreach ($cart as $pid => $qty) {
        if (!isset($productMap[$pid])) continue;
        $name = $productMap[$pid]['name'];
        $price = $productMap[$pid]['price'];
        $items[] = ['id'=>$pid,'name'=>$name,'price'=>$price,'qty'=>$qty,'subtotal'=>$price*$qty];
        $total += $price*$qty;
    }
    $order_id = time() . rand(100,999);
    $order = ['id'=>$order_id,'customer'=>$customer,'address'=>$address,'items'=>$items,'total'=>$total,'created_at'=>date('Y-m-d H:i:s')];
    $orders = read_json(ORDERS_FILE);
    $orders[] = $order;
    write_json_atomic(ORDERS_FILE, $orders);
    // kurangi stok
    foreach ($products as &$p) {
        $pid = $p['id'];
        if (isset($cart[$pid])) {
            $p['stock'] = max(0, $p['stock'] - $cart[$pid]);
        }
    }
    write_json_atomic(PRODUCTS_FILE, $products);
    $_SESSION['cart'] = [];
    $_SESSION['flash_ok'] = 'Checkout berhasil. ID Pesanan: ' . $order_id;
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
    exit;
}

// Export orders ke CSV (admin)
if (isset($_GET['action']) && $_GET['action'] === 'export_orders' && !empty($_SESSION['is_admin'])) {
    $orders = read_json(ORDERS_FILE);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=orders_' . date('Ymd_His') . '.csv');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Order ID','Customer','Address','Created At','Total','Items (name x qty)']);
    foreach ($orders as $o) {
        $items = [];
        foreach ($o['items'] as $it) $items[] = $it['name'] . ' x ' . $it['qty'];
        fputcsv($out, [$o['id'],$o['customer'],$o['address'],$o['created_at'],$o['total'],implode('; ', $items)]);
    }
    fclose($out);
    exit;
}

// View invoice printable
if (isset($_GET['action']) && $_GET['action'] === 'view_invoice') {
    $oid = $_GET['id'] ?? '';
    $orders = read_json(ORDERS_FILE);
    $order = null;
    foreach ($orders as $o) if ($o['id'] == $oid) { $order = $o; break; }
    if (!$order) {
        echo "Pesanan tidak ditemukan.";
        exit;
    }
    // Output printable HTML
    ?>
    <!doctype html>
    <html>
      <head>
        <meta charset="utf-8">
        <title>Invoice <?= htmlspecialchars($order['id']) ?></title>
        <style>
          body{font-family:Arial; padding:20px;}
          .box{max-width:800px;margin:auto;border:1px solid #ddd;padding:20px;}
          table{width:100%;border-collapse:collapse}
          th,td{padding:8px;border-bottom:1px solid #eee;text-align:left}
          .total{font-weight:bold}
        </style>
      </head>
      <body>
        <div class="box">
          <h2>Invoice / Struk</h2>
          <div>Order ID: <?=htmlspecialchars($order['id'])?></div>
          <div>Tanggal: <?=htmlspecialchars($order['created_at'])?></div>
          <div>Pelanggan: <?=htmlspecialchars($order['customer'])?></div>
          <div>Alamat: <?=htmlspecialchars($order['address'])?></div>
          <hr>
          <table>
            <thead><tr><th>Produk</th><th>Harga</th><th>Qty</th><th>Subtotal</th></tr></thead>
            <tbody>
            <?php foreach ($order['items'] as $it): ?>
              <tr>
                <td><?=htmlspecialchars($it['name'])?></td>
                <td><?=rupiah($it['price'])?></td>
                <td><?=$it['qty']?></td>
                <td><?=rupiah($it['subtotal'])?></td>
              </tr>
            <?php endforeach; ?>
              <tr><td colspan="3" style="text-align:right" class="total">Total</td><td class="total"><?=rupiah($order['total'])?></td></tr>
            </tbody>
          </table>
          <hr>
          <button onclick="window.print()">Cetak / Save as PDF</button>
        </div>
      </body>
    </html>
    <?php
    exit;
}

// reload for display
$products = read_json(PRODUCTS_FILE);
$orders = read_json(ORDERS_FILE);

// Halaman yang aktif: default home atau cart
$page = $_GET['page'] ?? 'home';

// Ambil flash messages
$flash_ok = $_SESSION['flash_ok'] ?? null; if ($flash_ok) unset($_SESSION['flash_ok']);
$flash_err = $_SESSION['flash_error'] ?? null; if ($flash_err) unset($_SESSION['flash_error']);

?>
<!doctype html>
<html lang="id">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Toko Sembako</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
      body{background:#f4f6f9}
      .card-product { min-height:150px }
      .navbar .btn { margin-left:8px }
      .admin-note { font-size:0.9rem; color:#666 }
    </style>
  </head>
  <body>
    <nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm mb-4">
      <div class="container">
        <a class="navbar-brand fw-bold" href="?">Toko Sembako</a>
        <div class="ms-auto d-flex align-items-center">
          <a class="btn btn-outline-primary me-2" href="?page=cart">Keranjang (<?=array_sum($_SESSION['cart'] ?? [])?>)</a>
          <?php if(!empty($_SESSION['is_admin'])): ?>
            <a class="btn btn-success me-2" href="?#admin">Admin</a>
            <a class="btn btn-danger" href="?action=admin_logout">Logout</a>
          <?php else: ?>
            <a class="btn btn-primary" href="#admin">Admin</a>
          <?php endif; ?>
        </div>
      </div>
    </nav>

    <div class="container mb-5">
      <?php if($flash_ok): ?>
        <div class="alert alert-success"><?=$flash_ok?></div>
      <?php endif; ?>
      <?php if($flash_err): ?>
        <div class="alert alert-danger"><?=$flash_err?></div>
      <?php endif; ?>

      <?php if($page === 'home'): ?>

      <!-- Produk -->
      <div class="row mb-4">
        <div class="col-12">
          <h3>Produk</h3>
        </div>
        <?php foreach($products as $p): ?>
          <div class="col-md-4 mb-3">
            <div class="card card-product h-100">
              <div class="card-body d-flex flex-column">
                <div class="d-flex justify-content-between">
                  <h5 class="card-title"><?=$p['name']?></h5>
                  <div class="fw-bold"><?=rupiah($p['price'])?></div>
                </div>
                <p class="card-text small text-muted mb-1"><?=htmlspecialchars($p['desc'] ?? '')?></p>
                <p class="small">Stok: <?= (int)$p['stock'] ?></p>

                <form method="post" class="mt-auto d-flex gap-2">
                  <input type="hidden" name="action" value="add_to_cart">
                  <input type="hidden" name="product_id" value="<?=$p['id']?>">
                  <input type="number" name="qty" value="1" min="1" max="<?=max(1,(int)$p['stock'])?>" class="form-control form-control-sm" style="width:90px">
                  <button class="btn btn-primary btn-sm" type="submit">Tambah ke Keranjang</button>
                  <?php if(!empty($_SESSION['is_admin'])): ?>
                    <a class="btn btn-outline-secondary btn-sm" href="#edit-<?=$p['id']?>">Edit</a>
                  <?php endif; ?>
                </form>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <?php endif; ?>

      <!-- Halaman Keranjang -->
      <?php if($page === 'cart'): ?>
        <h3>Keranjang</h3>
        <div class="card p-3 mb-3">
          <?php $cart = $_SESSION['cart'] ?? []; ?>
          <?php if(empty($cart)): ?>
            <div class="small text-muted">Keranjang kosong.</div>
          <?php else: ?>
            <form method="post">
              <input type="hidden" name="action" value="update_cart">
              <table class="table">
                <thead><tr><th>Produk</th><th>Harga</th><th>Qty</th><th>Subtotal</th></tr></thead>
                <tbody>
                  <?php $grand=0; foreach($cart as $pid=>$qty):
                    list($k,$prod) = find_product_by_id($products,$pid);
                    if (!$prod) continue;
                    $sub = $prod['price'] * $qty; $grand += $sub;
                  ?>
                    <tr>
                      <td><?=htmlspecialchars($prod['name'])?></td>
                      <td><?=rupiah($prod['price'])?></td>
                      <td><input type="number" name="qty[<?=$prod['id']?>]" value="<?=$qty?>" min="0" class="form-control" style="width:120px"></td>
                      <td><?=rupiah($sub)?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>

              <div class="d-flex gap-2">
                <button class="btn btn-primary" type="submit">Update Keranjang</button>
                <a class="btn btn-danger" href="?action=clear_cart">Kosongkan Keranjang</a>
              </div>
            </form>

            <hr>
            <h5>Total: <?=rupiah($grand)?></h5>

            <h6 class="mt-3">Checkout</h6>
            <form method="post" class="row g-2">
              <input type="hidden" name="action" value="checkout">
              <div class="col-md-4"><input class="form-control" name="customer" placeholder="Nama lengkap" required></div>
              <div class="col-md-6"><input class="form-control" name="address" placeholder="Alamat lengkap" required></div>
              <div class="col-md-2"><button class="btn btn-success w-100" type="submit">Bayar / Buat Pesanan</button></div>
            </form>

          <?php endif; ?>
        </div>
      <?php endif; ?>

      <!-- Admin Panel -->
      <div id="admin" class="mb-4">
        <h3>Admin Panel</h3>
        <?php if(empty($_SESSION['is_admin'])): ?>
          <div class="card p-3">
            <form method="post" class="row g-2">
              <input type="hidden" name="action" value="admin_login">
              <div class="col-md-6"><input type="password" name="password" class="form-control" placeholder="Password Admin" required></div>
              <div class="col-md-6"><button class="btn btn-primary" type="submit">Login</button></div>
            </form>
          </div>
        <?php else: ?>
          <div class="card p-3">
            <div class="d-flex justify-content-between align-items-center mb-3">
              <div>
                <div class="admin-note">Anda login sebagai admin.</div>
              </div>
              <div>
                <a href="?action=export_orders" class="btn btn-outline-secondary">Export Pesanan (CSV)</a>
                <a href="?action=admin_logout" class="btn btn-outline-danger">Logout</a>
              </div>
            </div>

            <h5>Tambah Produk</h5>
            <form method="post" class="row g-2 mb-3">
              <input type="hidden" name="action" value="add_product">
              <div class="col-md-4"><input name="name" class="form-control" placeholder="Nama produk" required></div>
              <div class="col-md-3"><input name="price" type="number" class="form-control" placeholder="Harga" required></div>
              <div class="col-md-2"><input name="stock" type="number" class="form-control" placeholder="Stok" required></div>
              <div class="col-md-3"><input name="desc" class="form-control" placeholder="Deskripsi (opsional)"></div>
              <div class="col-12"><button class="btn btn-success mt-2">Tambah</button></div>
            </form>

            <h5>Daftar Produk</h5>
            <?php foreach($products as $p): ?>
              <div id="edit-<?=$p['id']?>" class="border p-2 mb-2 rounded">
                <form method="post" class="row g-2 align-items-center">
                  <input type="hidden" name="action" value="edit_product">
                  <input type="hidden" name="id" value="<?=$p['id']?>">
                  <div class="col-md-3"><input name="name" class="form-control" value="<?=htmlspecialchars($p['name'])?>"></div>
                  <div class="col-md-2"><input name="price" type="number" class="form-control" value="<?=$p['price']?>"></div>
                  <div class="col-md-2"><input name="stock" type="number" class="form-control" value="<?=$p['stock']?>"></div>
                  <div class="col-md-3"><input name="desc" class="form-control" value="<?=htmlspecialchars($p['desc'] ?? '')?>"></div>
                  <div class="col-md-2 d-flex gap-2">
                    <button class="btn btn-primary btn-sm">Simpan</button>
                    <a class="btn btn-outline-danger btn-sm" href="?action=delete_product&id=<?=$p['id']?>" onclick="return confirm('Hapus produk?')">Hapus</a>
                  </div>
                </form>
              </div>
            <?php endforeach; ?>

            <h5 class="mt-3">Riwayat Pesanan</h5>
            <?php if(empty($orders)): ?>
              <div class="small text-muted">Belum ada pesanan</div>
            <?php else: ?>
              <table class="table">
                <thead><tr><th>ID</th><th>Pelanggan</th><th>Total</th><th>Tanggal</th><th>Aksi</th></tr></thead>
                <tbody>
                  <?php foreach($orders as $o): ?>
                    <tr>
                      <td><?=htmlspecialchars($o['id'])?></td>
                      <td><?=htmlspecialchars($o['customer'])?></td>
                      <td><?=rupiah($o['total'])?></td>
                      <td><?=htmlspecialchars($o['created_at'])?></td>
                      <td>
                        <a class="btn btn-sm btn-outline-primary" href="?action=view_invoice&id=<?=urlencode($o['id'])?>" target="_blank">Cetak/Invoice</a>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            <?php endif; ?>

          </div>
        <?php endif; ?>
      </div>

      <footer class="text-center text-muted mt-5">
        <small>Catatan: aplikasi demo — untuk produksi gunakan DB, validasi lebih ketat, dan sistem autentikasi aman.</small>
      </footer>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
  </body>
</html>