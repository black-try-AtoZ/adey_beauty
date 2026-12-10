<?php

require_once __DIR__ . '/../scripts/legacy_receipt_conversion.php';

function assert_receipt_test($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function mock_authenticated_asset($publicId) {
    return [
        'public_id' => $publicId,
        'resource_type' => 'image',
        'type' => 'authenticated',
        'secure_url' => 'https://res.cloudinary.com/test-cloud/image/authenticated/v123/' . $publicId . '.jpg'
    ];
}

$receipt = ['id' => 17, 'cloudinary_public_id' => 'receipts/order-17', 'secure_receipt_url' => 'old'];
$calls = [];
$savedUrl = null;
$result = convert_legacy_receipt_to_authenticated(
    $receipt,
    static function ($publicId, $type) use (&$calls) {
        $calls[] = 'inspect:' . $type;
        if ($type === 'upload') {
            return ['public_id' => $publicId, 'resource_type' => 'image', 'type' => 'upload'];
        }
        return mock_authenticated_asset($publicId);
    },
    static function ($publicId, $fromType) use (&$calls) {
        $calls[] = 'rename:' . $fromType;
    },
    static function ($url) use (&$calls, &$savedUrl) {
        assert_receipt_test(end($calls) === 'inspect:authenticated', 'Database update preceded Cloudinary verification.');
        $calls[] = 'save';
        $savedUrl = $url;
    }
);
assert_receipt_test($calls === ['inspect:upload', 'rename:upload', 'inspect:authenticated', 'save'], 'Public asset conversion sequence was incorrect.');
assert_receipt_test($result['converted'] === true && $savedUrl === mock_authenticated_asset($receipt['cloudinary_public_id'])['secure_url'], 'Converted asset URL was not persisted.');

$calls = [];
$result = convert_legacy_receipt_to_authenticated(
    $receipt,
    static function ($publicId, $type) use (&$calls) {
        $calls[] = 'inspect:' . $type;
        return $type === 'upload' ? null : mock_authenticated_asset($publicId);
    },
    static function () use (&$calls) {
        $calls[] = 'rename';
    },
    static function () use (&$calls) {
        $calls[] = 'save';
    }
);
assert_receipt_test($calls === ['inspect:upload', 'inspect:authenticated', 'save'], 'Retry did not safely finalize an already-converted asset.');
assert_receipt_test($result['converted'] === false, 'Retry incorrectly reported a new conversion.');

foreach ([
    'rename failure' => static function ($publicId, $type) {
        if ($type === 'upload') return ['public_id' => $publicId, 'resource_type' => 'image', 'type' => 'upload'];
        return null;
    },
    'wrong delivery type' => static function ($publicId, $type) {
        return $type === 'upload' ? null : [
            'public_id' => $publicId,
            'resource_type' => 'image',
            'type' => 'upload',
            'secure_url' => 'https://res.cloudinary.com/test-cloud/image/upload/' . $publicId . '.jpg'
        ];
    }
] as $failure => $inspect) {
    $saved = false;
    try {
        convert_legacy_receipt_to_authenticated(
            $receipt,
            $inspect,
            static function () use ($failure) {
                if ($failure === 'rename failure') throw new RuntimeException('Mock rename failed.');
            },
            static function () use (&$saved) {
                $saved = true;
            }
        );
        throw new RuntimeException('Expected mock failure was not raised: ' . $failure);
    } catch (RuntimeException $e) {
        assert_receipt_test(!$saved, 'Database URL was changed after ' . $failure . '.');
    }
}

echo "Mock conversion tests passed.\n";
