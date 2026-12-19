<?php

// Allow execution only from the command line
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../functions.php';
$adminEmail = 'admin@email.com';
$check = db()->prepare('SELECT id FROM users WHERE email=?');
$check->execute([$adminEmail]);
if (!$check->fetch()) {
  $stmt=db()->prepare("INSERT INTO users(name,email,password,is_admin,role,must_change_password,auth_version) VALUES(?,?,?,1,'administrator',1,1)");
  $stmt->execute(['Admin User',$adminEmail,password_hash('123456',PASSWORD_DEFAULT)]);
}
$data=json_decode(file_get_contents(__DIR__.'/products_seed.json'),true);
$exists=(int)db()->query('SELECT COUNT(*) FROM products')->fetchColumn();
if ($exists===0) {
 $stmt=db()->prepare('INSERT INTO products(product_code,name,image,description,brand,category,skin_type,price,stock,rating,num_reviews) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
 foreach($data as $p) $stmt->execute([$p['product_code'],$p['name'],$p['image'],$p['description'],$p['brand'],$p['category'],$p['skin_type'],$p['price'],$p['stock'],$p['rating'],$p['num_reviews']]);
}
echo 'Seed complete. Demo administrator: admin@email.com / 123456. Change this password at first login before using the account.';
