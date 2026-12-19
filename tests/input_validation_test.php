<?php
require_once __DIR__ . '/../includes/validation.php';

$tests = 0;
$failures = 0;

function check_validation($condition, $label) {
    global $tests, $failures;
    $tests++;
    if ($condition) {
        echo "PASS: {$label}\n";
    } else {
        echo "FAIL: {$label}\n";
        $failures++;
    }
}

$validNames = [
    'Abel Haile',
    'Mekdes-Tesfaye',
    "O'Connor",
    'ሊያ አያሌው',
    'Name With Spaces',
];

foreach ($validNames as $name) {
    check_validation(validate_person_name($name) === null, "Accept person name: {$name}");
}

$invalidNames = ['12345', 'Abel123', 'Mekdes@', '', 'A-1'];

foreach ($invalidNames as $name) {
    check_validation(validate_person_name($name) !== null, 'Reject invalid person name: ' . json_encode($name));
}

check_validation(
    validate_text_input('A review with numbers 123 and punctuation!', 'Comment', 10, 2000) === null,
    'Allow normal written comments with numbers and punctuation'
);

check_validation(
    validate_text_input("Bad\x01Text", 'Comment', 1, 2000) !== null,
    'Reject control characters in text'
);

foreach (['0912345678', '123456', '123456789012345678901234567890'] as $number) {
    check_validation(
        validate_payment_account_number($number) === null,
        'Accept numeric payment account number: ' . $number
    );
}

foreach (['12345', '12345A', '+251912345678', '1234567890123456789012345678901'] as $number) {
    check_validation(
        validate_payment_account_number($number) !== null,
        'Reject invalid payment account number: ' . $number
    );
}

check_validation(validate_catalog_text('Vitamin C 10%', 'Product name', 2, 190) === null, 'Accept product names containing letters and numbers');
check_validation(validate_catalog_text('3CE SPF 50', 'Brand', 2, 120) === null, 'Accept brand names containing letters and numbers');
check_validation(validate_catalog_text('123456', 'Product name', 2, 190) !== null, 'Reject numeric-only product names');
check_validation(validate_catalog_text('!!!', 'Category', 2, 100) !== null, 'Reject symbol-only product categories');

check_validation(validate_payment_reference([], true) !== null, 'Reject array submitted as optional transaction reference');
check_validation(validate_payment_reference('   ', true) === null, 'Allow whitespace-only optional transaction reference');
check_validation(validate_payment_reference('', true) === null, 'Allow an empty optional transaction reference');
check_validation(validate_payment_reference('TRX-2026/12_ABC.123', true) === null, 'Accept a valid transaction reference');
check_validation(validate_payment_reference('<script>alert(1)</script>', true) !== null, 'Reject an unsafe transaction reference');

check_validation(is_valid_ethiopian_mobile_number('+251 91 234 5678'), 'Accept formatted Ethiopian mobile number');
check_validation(is_valid_ethiopian_mobile_number('0912345678'), 'Accept Ethiopian mobile number with leading zero');
check_validation(!is_valid_ethiopian_mobile_number('0612345678'), 'Reject unsupported Ethiopian mobile prefix');
check_validation(!is_valid_ethiopian_mobile_number('09123ABC78'), 'Reject letters in Ethiopian mobile number');

check_validation(is_valid_international_phone_number('+1 (212) 555-1234'), 'Accept formatted international phone number');
check_validation(is_valid_international_phone_number('+251 91 234 5678'), 'Accept Ethiopian phone in contact form');
check_validation(!is_valid_international_phone_number('abcdefghi'), 'Reject letters in contact phone');
check_validation(!is_valid_international_phone_number('123'), 'Reject too-short contact phone');

check_validation(
    preg_match('/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/', '2381.50') === 1,
    'Accept a price with two decimal places'
);
check_validation(
    preg_match('/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/', '23ABC') !== 1,
    'Reject letters in numeric amount'
);
check_validation(
    preg_match('/\A(0|[1-9][0-9]{0,8})\z/', '250') === 1,
    'Accept whole-number stock quantity'
);
check_validation(
    preg_match('/\A(0|[1-9][0-9]{0,8})\z/', '2.5') !== 1,
    'Reject decimal stock quantity'
);

echo "\nValidation tests: {$tests}\n";
echo "Failures: {$failures}\n";

exit($failures === 0 ? 0 : 1);
