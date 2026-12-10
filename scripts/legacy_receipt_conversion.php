<?php

function convert_legacy_receipt_to_authenticated(
    array $receipt,
    callable $inspectAsset,
    callable $changeDeliveryType,
    callable $saveUrl
) {
    $receiptId = (int)($receipt['id'] ?? 0);
    $publicId = (string)($receipt['cloudinary_public_id'] ?? '');
    if ($receiptId < 1 || $publicId === '') {
        throw new RuntimeException('Receipt ID or Cloudinary public ID is missing.');
    }

    $asset = $inspectAsset($publicId, 'upload');
    $converted = false;
    if ($asset === null) {
        $asset = $inspectAsset($publicId, 'authenticated');
    } else {
        if (($asset['type'] ?? null) !== 'upload'
            || ($asset['public_id'] ?? null) !== $publicId
            || ($asset['resource_type'] ?? null) !== 'image') {
            throw new RuntimeException('Cloudinary returned an unexpected public receipt asset.');
        }
        $changeDeliveryType($publicId, 'upload');
        $asset = $inspectAsset($publicId, 'authenticated');
        $converted = true;
    }

    if (!is_array($asset)
        || ($asset['type'] ?? null) !== 'authenticated'
        || ($asset['public_id'] ?? null) !== $publicId
        || ($asset['resource_type'] ?? null) !== 'image') {
        throw new RuntimeException('Cloudinary did not confirm the authenticated receipt asset.');
    }

    $newUrl = (string)($asset['secure_url'] ?? '');
    $urlParts = parse_url($newUrl);
    if (!is_array($urlParts)
        || ($urlParts['scheme'] ?? null) !== 'https'
        || strtolower($urlParts['host'] ?? '') !== 'res.cloudinary.com'
        || strpos($urlParts['path'] ?? '', '/image/authenticated/') === false) {
        throw new RuntimeException('Cloudinary returned an invalid authenticated receipt URL.');
    }

    $saveUrl($newUrl);
    return ['url' => $newUrl, 'converted' => $converted];
}
