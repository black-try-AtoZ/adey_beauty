<?php
require_once __DIR__.'/../functions.php';
require_admin();

$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'save';
    $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    if ($id === false) $id = 0;

    if ($action === 'delete') {
        if ($id < 1) { flash('Invalid product.', 'error'); redirect('products.php'); }
        try {
            $find = db()->prepare('SELECT image_public_id FROM products WHERE id=?');
            $find->execute([$id]);
            $oldPublicId = $find->fetchColumn();
            $delete = db()->prepare('DELETE FROM products WHERE id=?');
            $delete->execute([$id]);
            if ($oldPublicId) cloudinary_delete_product_image($oldPublicId);
            flash('Product deleted.');
        } catch (PDOException $e) {
            flash('Cannot delete a product already included in an order.', 'error');
        }
        redirect('products.php');
    }

    $fields = [];
    foreach (['name'=>[2,190], 'description'=>[1,10000], 'brand'=>[2,120], 'category'=>[2,100], 'skin_type'=>[2,120]] as $field=>$limits) {
        $value = $_POST[$field] ?? null;
        $validation = $field === 'description'
            ? validate_text_input($value, 'Description', $limits[0], $limits[1])
            : validate_catalog_text($value, ucfirst(str_replace('_',' ',$field)), $limits[0], $limits[1]);
        if ($validation) $error = $validation;
        $fields[$field] = is_string($value) ? trim($value) : '';
    }
    $priceRaw = $_POST['price'] ?? null;
    $stockRaw = $_POST['stock'] ?? null;
    if (!is_string($priceRaw) || !preg_match('/^(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?$/', $priceRaw) || (float)$priceRaw <= 0) {
        $error = 'Enter a valid product price greater than zero with up to two decimal places.';
    }
    if (!is_string($stockRaw) || !preg_match('/^(0|[1-9][0-9]{0,8})$/', $stockRaw)) {
        $error = 'Stock must be a non-negative whole number.';
    }
    $imageValidation = validate_product_image_upload($_FILES['product_image'] ?? []);
    if (is_string($imageValidation)) $error = $imageValidation;
    if (!$id && empty($_FILES['product_image']['name'])) $error = 'Please upload a product image when creating a new product.';

    if ($error === '') {
        $oldPublicId = null;
        $newUpload = null;
        try {
            if ($id) {
                $oldStmt = db()->prepare('SELECT image,image_public_id FROM products WHERE id=?');
                $oldStmt->execute([$id]);
                $old = $oldStmt->fetch();
                if (!$old) throw new RuntimeException('Product not found.');
                $image = $old['image'];
                $oldPublicId = $old['image_public_id'];
            } else {
                $image = 'images/product-1.jpg';
            }
            if (!empty($_FILES['product_image']['name'])) {
                $newUpload = cloudinary_upload_product_image($_FILES['product_image']['tmp_name'], $imageValidation['mime']);
                $image = $newUpload['url'];
            }
            if ($id) {
                $stmt = db()->prepare('UPDATE products SET name=?,image=?,image_public_id=?,description=?,brand=?,category=?,skin_type=?,price=?,stock=? WHERE id=?');
                $stmt->execute([$fields['name'],$image,$newUpload['public_id']??$oldPublicId,$fields['description'],$fields['brand'],$fields['category'],$fields['skin_type'],(float)$priceRaw,(int)$stockRaw,$id]);
            } else {
                // Retry-safe product code allocation under a table-level row lock is
                // not available in the legacy schema; retry a small number of times.
                $created = false;
                for ($attempt=0; $attempt<3 && !$created; $attempt++) {
                    $code = (int)db()->query('SELECT COALESCE(MAX(product_code),0)+1 FROM products')->fetchColumn();
                    try {
                        $stmt = db()->prepare('INSERT INTO products(product_code,name,image,image_public_id,description,brand,category,skin_type,price,stock) VALUES(?,?,?,?,?,?,?,?,?,?)');
                        $stmt->execute([$code,$fields['name'],$image,$newUpload['public_id']??null,$fields['description'],$fields['brand'],$fields['category'],$fields['skin_type'],(float)$priceRaw,(int)$stockRaw]);
                        $created = true;
                    } catch (PDOException $e) {
                        if (($e->errorInfo[1] ?? null) != 1062 || $attempt === 2) throw $e;
                    }
                }
            }
            if ($newUpload && $oldPublicId && $oldPublicId !== $newUpload['public_id']) cloudinary_delete_product_image($oldPublicId);
            flash($id ? 'Product updated.' : 'Product created.');
            redirect('products.php');
        } catch (Throwable $e) {
            if ($newUpload && !empty($newUpload['public_id'])) cloudinary_delete_product_image($newUpload['public_id']);
            error_log('Product save failed: '.$e->getMessage());
            $error = 'Product could not be saved. Check the image storage configuration and try again.';
        }
    }
}

$edit = null;
if (isset($_GET['edit'])) {
    $editId = filter_var($_GET['edit'], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if ($editId !== false) { $s=db()->prepare('SELECT * FROM products WHERE id=?'); $s->execute([$editId]); $edit=$s->fetch() ?: null; }
}
$pageTitle='Manage products';
require '_header.php';
$rows=db()->query('SELECT * FROM products ORDER BY id DESC')->fetchAll();
?>
<h1 class="section-title">Manage products</h1>
<?php if($error): ?><div class="alert alert-error"><?=e($error)?></div><?php endif; ?>
<div class="admin-columns">
<form class="panel" method="post" enctype="multipart/form-data">
<h2><?=$edit?'Edit product':'Add product'?></h2>
<input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="id" value="<?=e($edit['id']??0)?>">
<?php foreach(['name'=>'Product name','brand'=>'Brand','category'=>'Category','skin_type'=>'Skin type','price'=>'Price (ETB)','stock'=>'Stock quantity'] as $key=>$label): ?>
<div class="form-group"><label for="product_<?=e($key)?>"><?=e($label)?></label><input id="product_<?=e($key)?>" class="form-control" type="<?= $key==='price'?'number':($key==='stock'?'number':'text') ?>" <?= $key==='price'?'min="0.01" max="99999999.99" step="0.01" inputmode="decimal"':($key==='stock'?'min="0" max="999999999" step="1" inputmode="numeric"':(in_array($key,['name','brand','category','skin_type'],true)?'minlength="2" pattern=".*[\p{L}].*" title="Include at least one letter."':'')) ?> name="<?=e($key)?>" value="<?=e($edit[$key]??($key==='brand'?'Adey Beauty':($key==='category'?'Skincare':($key==='skin_type'?'All Skin Types':''))))?>" maxlength="<?= $key==='name'?190:($key==='brand'||$key==='skin_type'?120:($key==='category'?100:30)) ?>" required></div>
<?php endforeach; ?>
<div class="form-group"><label for="product_image">Product image (JPEG, PNG or WebP; max 8 MB) <?=$edit?'— choose only to replace current image':'— required'?></label><input id="product_image" class="form-control" type="file" name="product_image" accept="image/jpeg,image/png,image/webp" <?=$edit?'':'required'?>></div>
<?php if($edit): ?><div class="form-group"><img src="<?=e(product_image($edit['image']))?>" alt="Current product image" style="max-width:140px;height:auto"></div><?php endif; ?>
<div class="form-group"><label for="product_description">Description</label><textarea id="product_description" class="form-control" name="description" rows="5" minlength="1" maxlength="10000" required><?=e($edit['description']??'')?></textarea></div>
<button class="btn" type="submit"><?=$edit?'Save changes':'Add product'?></button><?php if($edit): ?> <a class="btn btn-outline" href="products.php">Cancel</a><?php endif; ?>
</form>
<div class="table-wrap"><table><thead><tr><th>Product</th><th>Price</th><th>Stock</th><th>Actions</th></tr></thead><tbody><?php foreach($rows as $p): ?><tr><td><?=e($p['name'])?></td><td><?=money($p['price'])?></td><td><?=(int)$p['stock']?></td><td class="actions"><a href="?edit=<?=(int)$p['id']?>">Edit</a><form method="post" class="inline-form" onsubmit="return confirm('Delete this product?')"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$p['id']?>"><button class="link-button" type="submit">Delete</button></form></td></tr><?php endforeach; ?></tbody></table></div>
</div>
<?php require __DIR__.'/../includes/footer.php'; ?>
