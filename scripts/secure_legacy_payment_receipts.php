<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../functions.php';
require_once __DIR__ . '/legacy_receipt_conversion.php';

$apply = in_array('--apply', $argv, true);
$confirmed = in_array('--confirm-cloudinary-changes', $argv, true);
if ($apply && !$confirmed) {
    fwrite(STDERR, "Refusing to change Cloudinary assets without --confirm-cloudinary-changes.\n");
    exit(2);
}
if (getenv('APP_ENV') === 'production' && $apply && !in_array('--confirm-production', $argv, true)) {
    fwrite(STDERR, "Production requires the additional --confirm-production flag.\n");
    exit(2);
}

$stmt = db()->query(
    "SELECT id,cloudinary_public_id,secure_receipt_url,mime_type
     FROM payment_receipts
     WHERE secure_receipt_url LIKE '%/image/upload/%'
     ORDER BY id"
);
$receipts = $stmt->fetchAll();
if (!$receipts) {
    echo "Legacy public receipts: 0\nReceipts requiring conversion: 0\n";
    if (!$apply) echo "Dry run only. No Cloudinary requests or database changes were made.\n";
    exit;
}
echo 'Legacy public receipts: ' . count($receipts) . PHP_EOL;
echo 'Receipts requiring conversion or database URL finalization: ' . count($receipts) . PHP_EOL;
echo "Receipt IDs:\n";
foreach ($receipts as $receipt) echo '  #' . (int)$receipt['id'] . PHP_EOL;

if (!$apply) {
    echo "Dry run only. No Cloudinary requests or database changes were made.\n";
    echo "Review the database backup and Cloudinary configuration before a confirmed apply run.\n";
    exit;
}

$failed = [];
foreach ($receipts as $receipt) {
    $receiptId = (int)$receipt['id'];
    $publicId = (string)$receipt['cloudinary_public_id'];
    $oldUrl = (string)$receipt['secure_receipt_url'];

    try {
        $result = convert_legacy_receipt_to_authenticated(
            $receipt,
            static function ($assetPublicId, $type) {
                return cloudinary_receipt_resource($assetPublicId, $type);
            },
            static function ($assetPublicId, $fromType) {
                cloudinary_change_receipt_type($assetPublicId, $fromType);
            },
            static function ($newUrl) use ($receiptId, $publicId, $oldUrl) {
                $update = db()->prepare(
                    'UPDATE payment_receipts
                     SET secure_receipt_url=?,updated_at=NOW()
                     WHERE id=? AND cloudinary_public_id=? AND secure_receipt_url=?'
                );
                $update->execute([$newUrl, $receiptId, $publicId, $oldUrl]);
                if ($update->rowCount() !== 1) {
                    throw new RuntimeException('Receipt row changed while it was being migrated.');
                }
            }
        );
        echo ($result['converted'] ? 'Converted' : 'Finalized previously converted')
            . ' receipt #' . $receiptId . PHP_EOL;
    } catch (Throwable $e) {
        $reason = preg_replace('/[\r\n\x00-\x1F]+/', ' ', $e->getMessage());
        foreach (['CLOUDINARY_API_KEY', 'CLOUDINARY_API_SECRET'] as $name) {
            $credential = getenv($name);
            if (is_string($credential) && $credential !== '') {
                $reason = str_replace($credential, '[redacted]', $reason);
            }
        }
        error_log('Legacy receipt conversion failed for receipt #' . $receiptId . ': ' . $reason);
        fwrite(STDERR, 'Failed to secure receipt #' . $receiptId . ': ' . $reason . PHP_EOL);
        $failed[] = $receiptId;
    }
}

if ($failed) {
    fwrite(STDERR, count($failed) . " receipt(s) failed. Rerun after resolving the reported reasons; completed rows are not selected again.\n");
    exit(1);
}

echo "Cloudinary confirmed authenticated delivery and the database URL was updated for every selected receipt.\n";
echo "CDN invalidation was requested by Cloudinary's rename operation; propagation and old-URL denial have not been independently verified.\n";
