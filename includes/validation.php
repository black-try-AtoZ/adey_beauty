<?php
function validate_text_input($value, $label, $minLength = 0, $maxLength = 255) {
    if (!is_string($value)) return $label . ' must be text.';
    $value = trim($value);
    if (preg_match('//u', $value) !== 1) return $label . ' contains invalid text.';
    if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
        return $label . ' contains invalid control characters.';
    }
    $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    if ($length < $minLength) return $label . ' is required.';
    if ($length > $maxLength) return $label . ' must be ' . $maxLength . ' characters or fewer.';
    return null;
}

function validate_person_name($value, $label = 'Name', $minLength = 2, $maxLength = 120) {
    $problem = validate_text_input($value, $label, $minLength, $maxLength);
    if ($problem !== null) return $problem;

    $name = trim($value);
    if (preg_match('/\A[\p{L}\p{M}]+(?:[ \'\x{2019}\x{02BC}\x{2010}-][\p{L}\p{M}]+)*\z/u', $name) !== 1) {
        return $label . ' may contain letters, spaces, hyphens and apostrophes only.';
    }
    return null;
}

function validate_catalog_text($value, $label, $minLength = 2, $maxLength = 190) {
    $problem = validate_text_input($value, $label, $minLength, $maxLength);
    if ($problem !== null) return $problem;

    if (preg_match('/\p{L}/u', trim($value)) !== 1) {
        return $label . ' must contain at least one letter.';
    }

    return null;
}

function validate_payment_account_number($value) {
    if (!is_string($value) || preg_match('/\A[0-9]{6,30}\z/', $value) !== 1) {
        return 'Account number must contain 6–30 digits only.';
    }
    return null;
}

function validate_payment_reference($value, $optional = true) {
    if (!is_string($value)) return 'Transaction reference must be text.';
    $value = trim($value);
    if ($optional && $value === '') return null;

    if (preg_match('~\A[A-Za-z0-9][A-Za-z0-9._:/-]{0,254}\z~', $value) !== 1) {
        return 'Enter a valid transaction reference using letters, digits, dots, underscores, colons, slashes or hyphens.';
    }
    return null;
}

function is_valid_ethiopian_mobile_number($value) {
    if (!is_string($value)) return false;
    $normalized = preg_replace('/[\s()-]+/', '', trim($value));
    return preg_match('/\A(?:\+251|251|0)(?:9|7)[0-9]{8}\z/', $normalized) === 1;
}

function is_valid_international_phone_number($value) {
    if (!is_string($value)) return false;
    $value = trim($value);
    if (preg_match('/\A\+?[0-9][0-9\s().-]{5,23}\z/', $value) !== 1) {
        return false;
    }
    $digits = preg_replace('/[^0-9]/', '', $value);
    return strlen($digits) >= 7 && strlen($digits) <= 15;
}
