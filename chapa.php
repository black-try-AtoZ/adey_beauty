<?php

class ChapaException extends RuntimeException {}
class ChapaVerificationException extends ChapaException {}

function chapa_mode() {
    $mode = getenv('CHAPA_MODE');
    return in_array($mode, ['test', 'live'], true) ? $mode : null;
}

function chapa_private_key() {
    $mode = chapa_mode();
    if ($mode === null) {
        return null;
    }
    $name = $mode === 'test' ? 'CHAPA_TEST_PRIVATE_KEY' : 'CHAPA_LIVE_PRIVATE_KEY';
    $key = getenv($name);
    return is_string($key) && trim($key) !== '' ? trim($key) : null;
}

function chapa_configured() {
    return chapa_private_key() !== null;
}

function chapa_webhook_configured() {
    $secret = getenv('CHAPA_WEBHOOK_SECRET');
    return is_string($secret) && trim($secret) !== '';
}

function chapa_amount_minor($amount) {
    if (!is_string($amount) && !is_int($amount)) {
        throw new ChapaException('The order total is invalid for Chapa.');
    }
    $amount = (string)$amount;
    if (!preg_match('/\A([0-9]+)(?:\.([0-9]{1,2}))?\z/', $amount, $matches)) {
        throw new ChapaException('The order total is invalid for Chapa.');
    }
    $whole = (int)$matches[1];
    $fraction = (int)str_pad($matches[2] ?? '', 2, '0');
    if ($whole > intdiv(PHP_INT_MAX - $fraction, 100)) {
        throw new ChapaException('The order total is outside Chapa limits.');
    }
    $minor = ($whole * 100) + $fraction;
    if ($minor < 100) {
        throw new ChapaException('Chapa payments must be at least ETB 1.00.');
    }
    return $minor;
}

function chapa_parse_minor_units($amount, $minimum = 100) {
    if ((!is_string($amount) && !is_int($amount))
        || !is_int($minimum)
        || $minimum < 0
        || !preg_match('/\A[0-9]+\z/', (string)$amount)) {
        throw new ChapaVerificationException('amount_mismatch');
    }
    $digits = ltrim((string)$amount, '0');
    $digits = $digits === '' ? '0' : $digits;
    if (strlen($digits) > strlen((string)PHP_INT_MAX)
        || (strlen($digits) === strlen((string)PHP_INT_MAX) && strcmp($digits, (string)PHP_INT_MAX) > 0)) {
        throw new ChapaVerificationException('amount_mismatch');
    }
    $minor = (int)$digits;
    if ($minor < $minimum) {
        throw new ChapaVerificationException('amount_mismatch');
    }
    return $minor;
}

function chapa_verification_amount_audit_metadata(array $rawVerificationResponse, array $attempt) {
    $data = is_array($rawVerificationResponse['data'] ?? null) ? $rawVerificationResponse['data'] : [];
    $providerAmount = null;
    $serviceFee = null;
    try {
        $providerAmount = chapa_parse_minor_units($data['amount'] ?? null);
    } catch (ChapaVerificationException $e) {
        $providerAmount = null;
    }
    if (array_key_exists('service_fee', $data)) {
        try {
            $serviceFee = chapa_parse_minor_units($data['service_fee'], 0);
        } catch (ChapaVerificationException $e) {
            $serviceFee = null;
        }
    }
    return [
        'merchant_subtotal_minor' => chapa_diagnostic_nonnegative_minor($attempt['amount_minor'] ?? null),
        'provider_amount_minor' => $providerAmount,
        'service_fee_minor' => $serviceFee
    ];
}

function chapa_diagnostic_numeric_value($value) {
    if (is_int($value)) {
        return (string)$value;
    }
    if (is_float($value) && is_finite($value)) {
        $encoded = json_encode($value, JSON_PRESERVE_ZERO_FRACTION);
        return is_string($encoded) ? $encoded : 'unavailable';
    }
    if (is_string($value)
        && strlen($value) <= 64
        && preg_match('/\A-?[0-9]+(?:\.[0-9]+)?\z/', $value)) {
        return $value;
    }
    return 'unavailable';
}

function chapa_diagnostic_nonnegative_minor($value) {
    if (is_int($value)) {
        return $value >= 0 ? $value : null;
    }
    if (is_float($value)) {
        return is_finite($value)
            && $value >= 0
            && floor($value) === $value
            && $value <= 9007199254740991
            ? (int)$value
            : null;
    }
    if (!is_string($value) || strlen($value) > 64 || !preg_match('/\A[0-9]+\z/', $value)) {
        return null;
    }
    $digits = ltrim($value, '0');
    $digits = $digits === '' ? '0' : $digits;
    if (strlen($digits) > strlen((string)PHP_INT_MAX)
        || (strlen($digits) === strlen((string)PHP_INT_MAX) && strcmp($digits, (string)PHP_INT_MAX) > 0)) {
        return null;
    }
    return (int)$digits;
}

function chapa_log_hosted_initialization_amount(array $payload) {
    $amount = $payload['amount'] ?? null;
    $currency = $payload['currency'] ?? null;
    $safeCurrency = is_string($currency) && preg_match('/\A[A-Z]{3}\z/', $currency)
        ? $currency
        : 'unavailable';
    error_log(
        'Chapa hosted request amount: amount=' . chapa_diagnostic_numeric_value($amount)
        . ' amount_type=' . gettype($amount)
        . ' currency=' . $safeCurrency
    );
}

function chapa_log_verification_amount_mismatch(array $data, array $attempt) {
    $providerAmount = $data['amount'] ?? null;
    $providerAmountValue = chapa_diagnostic_numeric_value($providerAmount);

    $parsedAmount = 'unavailable';
    $parsedProviderAmount = null;
    try {
        $parsedProviderAmount = chapa_parse_minor_units($providerAmount);
        $parsedAmount = (string)$parsedProviderAmount;
    } catch (ChapaVerificationException $e) {
        $parsedAmount = 'unparseable';
    }

    $serviceFee = $data['service_fee'] ?? null;
    $serviceFeeValue = chapa_diagnostic_numeric_value($serviceFee);
    $parsedServiceFee = null;
    try {
        $parsedServiceFee = chapa_parse_minor_units($serviceFee, 0);
    } catch (ChapaVerificationException $e) {
    }
    $expectedAmount = chapa_diagnostic_nonnegative_minor($attempt['amount_minor'] ?? null);
    $providerMinusFee = $parsedProviderAmount !== null && $parsedServiceFee !== null
        ? (string)($parsedProviderAmount - $parsedServiceFee)
        : 'unavailable';
    $providerMinusExpected = $parsedProviderAmount !== null && $expectedAmount !== null
        ? (string)($parsedProviderAmount - $expectedAmount)
        : 'unavailable';

    $currency = $data['currency'] ?? null;
    $safeCurrency = is_string($currency) && preg_match('/\A[A-Z]{3}\z/', $currency)
        ? $currency
        : 'unavailable';
    $merchantReference = $data['merchant_reference'] ?? null;
    $merchantReferenceMatches = is_string($merchantReference)
        && hash_equals((string)($attempt['merchant_reference'] ?? ''), $merchantReference);

    error_log(
        'Chapa verification amount mismatch: provider_amount=' . $providerAmountValue
        . ' provider_amount_type=' . gettype($providerAmount)
        . ' expected_amount_minor=' . ($expectedAmount === null ? 'unavailable' : (string)$expectedAmount)
        . ' parsed_provider_amount_minor=' . $parsedAmount
        . ' service_fee=' . $serviceFeeValue
        . ' service_fee_type=' . gettype($serviceFee)
        . ' parsed_service_fee_minor=' . ($parsedServiceFee === null ? 'unparseable' : (string)$parsedServiceFee)
        . ' provider_amount_minus_service_fee_minor=' . $providerMinusFee
        . ' provider_amount_minus_expected_minor=' . $providerMinusExpected
        . ' currency=' . $safeCurrency
        . ' merchant_reference_matches=' . ($merchantReferenceMatches ? 'true' : 'false')
    );
}

function chapa_phone_number($phone) {
    $phone = preg_replace('/[\s().-]+/', '', trim((string)$phone));
    if (preg_match('/\A0[79][0-9]{8}\z/', $phone)) {
        return $phone;
    }
    if (preg_match('/\A[79][0-9]{8}\z/', $phone)) {
        return '0' . $phone;
    }
    if (preg_match('/\A\+251([79][0-9]{8})\z/', $phone, $matches)) {
        return '+251' . $matches[1];
    }
    return null;
}

function chapa_new_merchant_reference() {
    return 'A' . strtoupper(bin2hex(random_bytes(9)));
}

function chapa_new_idempotency_key() {
    return bin2hex(random_bytes(32));
}

function chapa_app_url() {
    $url = trim((string)getenv('APP_URL'));
    $parts = $url === '' ? false : parse_url($url);
    if (!is_array($parts)
        || !in_array($parts['scheme'] ?? '', ['https', 'http'], true)
        || empty($parts['host'])
        || isset($parts['user'])
        || isset($parts['pass'])
        || isset($parts['query'])
        || isset($parts['fragment'])) {
        throw new ChapaException('Set APP_URL to the application base URL before enabling Chapa.');
    }
    $host = strtolower($parts['host']);
    $isLocal = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    if (($parts['scheme'] !== 'https')
        && !($isLocal && in_array(getenv('APP_ENV'), ['development', 'test'], true))) {
        throw new ChapaException('Chapa requires an HTTPS APP_URL.');
    }
    return rtrim($url, '/');
}

function chapa_checkout_available() {
    if (!chapa_configured() || !chapa_webhook_configured()) {
        return false;
    }
    try {
        chapa_app_url();
        return true;
    } catch (ChapaException $e) {
        return false;
    }
}

function chapa_api_base_url() {
    $base = 'https://api.chapa.global';
    if (getenv('APP_ENV') === 'test') {
        $testBase = getenv('CHAPA_TEST_API_BASE_URL');
        if ($testBase !== false && $testBase !== '') {
            $parts = parse_url($testBase);
            if (!is_array($parts)
                || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)
                || !in_array(strtolower($parts['host'] ?? ''), ['127.0.0.1', 'localhost', '::1'], true)
                || isset($parts['user'])
                || isset($parts['pass'])
                || isset($parts['query'])
                || isset($parts['fragment'])) {
                throw new ChapaException('The test Chapa endpoint must use loopback.');
            }
            $base = rtrim($testBase, '/');
        }
    }
    return $base;
}

function chapa_stream_transport($method, $url, array $headers, $body = null) {
    $headerLines = [];
    foreach ($headers as $name => $value) {
        $headerLines[] = $name . ': ' . $value;
    }
    $options = [
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headerLines),
            'timeout' => 20,
            'ignore_errors' => true,
            'follow_location' => 0,
            'max_redirects' => 0
        ],
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true
        ]
    ];
    if ($body !== null) {
        $options['http']['content'] = $body;
    }
    $context = stream_context_create($options);
    $responseBody = @file_get_contents($url, false, $context);
    $status = 0;
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('/\AHTTP\/\S+\s+([0-9]{3})/', $line, $matches)) {
            $status = (int)$matches[1];
        }
    }
    if ($responseBody === false || $status === 0) {
        throw new ChapaException('Chapa could not be reached. Please try again.');
    }
    return ['status' => $status, 'body' => $responseBody];
}

function chapa_http_error($status) {
    switch ((int)$status) {
        case 400:
            return 'Chapa rejected the payment details.';
        case 401:
            return 'Chapa rejected the configured private key.';
        case 403:
            return 'The configured Chapa key does not match CHAPA_MODE.';
        case 404:
            return 'Chapa could not find this payment.';
        case 409:
            return 'Chapa reported a duplicate merchant reference. Retry the same payment operation.';
        case 429:
            return 'Chapa is rate limiting requests. Please retry shortly.';
        case 500:
            return 'Chapa is temporarily unable to process this payment.';
        default:
            return 'Chapa could not complete the payment request.';
    }
}

function chapa_diagnostic_api_path($path) {
    if (in_array($path, ['/v2/payments/methods', '/v2/payments/hosted'], true)) {
        return $path;
    }
    if (is_string($path) && preg_match('/\A\/v2\/payments\/[^\/]+\/verify\z/', $path)) {
        return '/v2/payments/{reference}/verify';
    }
    return '/unknown';
}

function chapa_safe_provider_error_code(array $response) {
    $error = is_array($response['error'] ?? null) ? $response['error'] : [];
    foreach ([$response['error_code'] ?? null, $response['code'] ?? null, $error['code'] ?? null] as $code) {
        if (is_string($code) && preg_match('/\A[A-Z][A-Z0-9_]{0,63}\z/', $code)) {
            $secrets = [chapa_private_key(), getenv('CHAPA_WEBHOOK_SECRET')];
            foreach ($secrets as $secret) {
                if (is_string($secret) && $secret !== '' && hash_equals($secret, $code)) {
                    continue 2;
                }
            }
            return $code;
        }
    }
    return null;
}

function chapa_safe_provider_message(array $response) {
    $error = is_array($response['error'] ?? null) ? $response['error'] : [];
    $message = $response['message'] ?? $error['message'] ?? null;
    if (!is_string($message) || strlen($message) > 120 || !preg_match('/\A[A-Za-z ]+\z/', $message)) {
        return null;
    }
    $allowedWords = [
        'a', 'amount', 'and', 'are', 'bad', 'complete', 'could', 'currency', 'duplicate',
        'enabled', 'error', 'exceeded', 'failed', 'forbidden', 'found', 'gateway', 'invalid',
        'is', 'key', 'limit', 'maximum', 'method', 'minimum', 'not', 'payment', 'please',
        'rate', 'reference', 'rejected', 'request', 'server', 'service', 'temporarily',
        'the', 'this', 'transaction', 'try', 'unauthorized', 'unavailable', 'unsupported'
    ];
    $words = preg_split('/\s+/', strtolower(trim($message)));
    if (!$words) {
        return null;
    }
    foreach ($words as $word) {
        if (!in_array($word, $allowedWords, true)) {
            return null;
        }
    }
    return trim($message);
}

function chapa_log_api_failure($method, $path, $status = null, ?array $providerResponse = null) {
    $method = in_array($method, ['GET', 'POST'], true) ? $method : 'UNKNOWN';
    $details = 'Chapa API request failed: method=' . $method
        . ' path=' . chapa_diagnostic_api_path($path);
    if (is_int($status)) {
        $details .= ' status=' . $status;
    }
    $code = $providerResponse === null ? null : chapa_safe_provider_error_code($providerResponse);
    if ($code !== null) {
        $details .= ' provider_code=' . $code;
    }
    $message = $providerResponse === null ? null : chapa_safe_provider_message($providerResponse);
    if ($message !== null) {
        $details .= ' provider_message="' . $message . '"';
    }
    error_log($details);
}

function chapa_api_request($method, $path, ?array $payload = null, $idempotencyKey = null, $transport = null) {
    $privateKey = chapa_private_key();
    if ($privateKey === null) {
        throw new ChapaException('Chapa is not configured. Set CHAPA_MODE and its matching private key.');
    }
    $headers = [
        'Authorization' => 'Bearer ' . $privateKey,
        'Accept' => 'application/json'
    ];
    $body = null;
    if ($payload !== null) {
        $headers['Content-Type'] = 'application/json';
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES);
        if (!is_string($body)) {
            throw new ChapaException('The Chapa payment request could not be prepared.');
        }
        if (!is_string($idempotencyKey) || !preg_match('/\A[a-f0-9]{64}\z/', $idempotencyKey)) {
            throw new ChapaException('A persisted Chapa idempotency key is required.');
        }
        $headers['Idempotency-Key'] = $idempotencyKey;
        if ($method === 'POST' && $path === '/v2/payments/hosted') {
            chapa_log_hosted_initialization_amount($payload);
        }
    }

    $transport = $transport ?? 'chapa_stream_transport';
    try {
        $response = $transport($method, chapa_api_base_url() . $path, $headers, $body);
    } catch (Throwable $e) {
        error_log(
            'Chapa API transport failed: method='
            . (in_array($method, ['GET', 'POST'], true) ? $method : 'UNKNOWN')
            . ' path=' . chapa_diagnostic_api_path($path)
            . ' exception=' . get_class($e)
        );
        throw $e;
    }
    if (!is_array($response)
        || !isset($response['status'], $response['body'])
        || !is_string($response['body'])) {
        chapa_log_api_failure($method, $path);
        throw new ChapaException('Chapa returned an invalid response.');
    }
    $status = (int)$response['status'];
    if ($status < 200 || $status >= 300) {
        $providerResponse = json_decode($response['body'], true);
        chapa_log_api_failure($method, $path, $status, is_array($providerResponse) ? $providerResponse : null);
        throw new ChapaException(chapa_http_error($status));
    }
    $decoded = json_decode($response['body'], true);
    if (!is_array($decoded)) {
        chapa_log_api_failure($method, $path, $status);
        throw new ChapaException('Chapa returned an invalid JSON response.');
    }
    if (($decoded['status'] ?? '') !== 'success') {
        chapa_log_api_failure($method, $path, $status, $decoded);
        throw new ChapaException('Chapa could not complete the payment request.');
    }
    return $decoded;
}

function chapa_validate_checkout_url($url) {
    $parts = parse_url((string)$url);
    $path = is_array($parts) && is_string($parts['path'] ?? null) ? $parts['path'] : null;
    $pathPresent = $path !== null;
    $pathLength = $pathPresent ? strlen($path) : 0;
    $segmentPath = $path ?? '';
    $pathStartsWithSlash = $pathPresent && $path !== '' && $path[0] === '/';
    if ($pathStartsWithSlash) {
        $segmentPath = substr($segmentPath, 1);
    }
    $pathSegments = $segmentPath === '' ? [] : explode('/', $segmentPath);
    $pathHasEmptySegment = in_array('', $pathSegments, true) || $path === '/';
    $pathHasDotSegment = false;
    foreach ($pathSegments as $pathSegment) {
        if ($pathSegment === '.' || $pathSegment === '..') {
            $pathHasDotSegment = true;
            break;
        }
    }
    $pathUsesPercentEncoding = $pathPresent && strpos($path, '%') !== false;
    $pathContainsOnlyUnreservedCharacters = $pathPresent
        && preg_match('/\A[A-Za-z0-9._~-]*\z/', str_replace('/', '', $path)) === 1;
    $countedSegments = $pathSegments;
    if ($pathLength > 1 && substr($path, -1) === '/' && $countedSegments) {
        array_pop($countedSegments);
    }
    $pathSegmentCount = count($countedSegments);
    $finalSegment = $pathSegments ? $pathSegments[count($pathSegments) - 1] : '';
    $finalSegmentLength = strlen($finalSegment);
    $finalSegmentMatchesReferencePattern = preg_match('/\A[A-Za-z0-9_-]+\z/', $finalSegment) === 1;
    $pathMatches = $pathPresent
        && $pathStartsWithSlash
        && $pathLength <= 512
        && $pathSegmentCount >= 1
        && $pathSegmentCount <= 8
        && !$pathHasEmptySegment
        && !$pathHasDotSegment
        && !$pathUsesPercentEncoding
        && $pathContainsOnlyUnreservedCharacters
        && $finalSegmentLength <= 255
        && $finalSegmentMatchesReferencePattern;
    $hasUserInfo = is_array($parts) && (isset($parts['user']) || isset($parts['pass']));
    $hasQuery = is_array($parts) && isset($parts['query']);
    $hasFragment = is_array($parts) && isset($parts['fragment']);
    $scheme = is_array($parts) && is_string($parts['scheme'] ?? null) ? $parts['scheme'] : null;
    $hostname = is_array($parts) && is_string($parts['host'] ?? null) ? $parts['host'] : null;
    $isValid = is_array($parts)
        && $scheme === 'https'
        && strtolower($hostname ?? '') === 'checkout.chapa.global'
        && !$hasUserInfo
        && !$hasQuery
        && !$hasFragment
        && $pathMatches;
    if (!$isValid) {
        $safeScheme = is_string($scheme) && preg_match('/\A[A-Za-z][A-Za-z0-9+.-]*\z/', $scheme)
            ? $scheme
            : 'unavailable';
        $safeHostname = is_string($hostname) && preg_match('/\A[A-Za-z0-9.-]{1,253}\z/', $hostname)
            ? strtolower($hostname)
            : 'unavailable';
        error_log(
            'Chapa checkout URL rejected: is_string=' . (is_string($url) ? 'true' : 'false')
            . ' scheme=' . $safeScheme
            . ' hostname=' . $safeHostname
            . ' has_userinfo=' . ($hasUserInfo ? 'true' : 'false')
            . ' has_query=' . ($hasQuery ? 'true' : 'false')
            . ' has_fragment=' . ($hasFragment ? 'true' : 'false')
            . ' path_present=' . ($pathPresent ? 'true' : 'false')
            . ' path_length=' . $pathLength
            . ' path_segment_count=' . $pathSegmentCount
            . ' path_has_empty_segment=' . ($pathHasEmptySegment ? 'true' : 'false')
            . ' path_has_dot_segment=' . ($pathHasDotSegment ? 'true' : 'false')
            . ' path_uses_percent_encoding=' . ($pathUsesPercentEncoding ? 'true' : 'false')
            . ' path_contains_only_unreserved_characters=' . ($pathContainsOnlyUnreservedCharacters ? 'true' : 'false')
            . ' final_segment_length=' . $finalSegmentLength
            . ' final_segment_matches_reference_pattern=' . ($finalSegmentMatchesReferencePattern ? 'true' : 'false')
            . ' path_matches_allowed_structure=' . ($pathMatches ? 'true' : 'false')
        );
        throw new ChapaException('Chapa returned an invalid checkout address.');
    }
    return (string)$url;
}

function chapa_checkout_reference($checkoutUrl) {
    $path = parse_url($checkoutUrl, PHP_URL_PATH);
    $reference = is_string($path) ? trim(basename(rtrim($path, '/'))) : '';
    if ($reference === '' || strlen($reference) > 255) {
        throw new ChapaException('Chapa returned an invalid payment reference.');
    }
    return $reference;
}

function chapa_validate_permitted_amount($amountMinor, $transport = null) {
    if (!is_int($amountMinor) || $amountMinor < 100) {
        throw new ChapaException('Chapa payments must be at least 100 ETB minor units.');
    }
    $response = chapa_api_request('GET', '/v2/payments/methods', null, null, $transport);
    if (!is_array($response['data'] ?? null)) {
        throw new ChapaException('Chapa returned invalid payment method limits.');
    }
    foreach ($response['data'] as $method) {
        if (!is_array($method) || ($method['can_process_payments'] ?? false) !== true) {
            continue;
        }
        $limits = $method['supported_currencies']['ETB'] ?? null;
        if (!is_array($limits)) {
            continue;
        }
        $countryLimits = $limits['countries']['ET'] ?? null;
        if (is_array($countryLimits)) {
            if (($countryLimits['is_enabled'] ?? true) !== true) {
                continue;
            }
            $minimum = $countryLimits['min_amount'] ?? $limits['default_min'] ?? null;
            $maximum = $countryLimits['max_amount'] ?? $limits['default_max'] ?? null;
        } else {
            $minimum = $limits['default_min'] ?? null;
            $maximum = $limits['default_max'] ?? null;
        }
        if ((!is_string($minimum) && !is_int($minimum))
            || (!is_string($maximum) && !is_int($maximum))
            || !preg_match('/\A[0-9]+\z/', (string)$minimum)
            || !preg_match('/\A[0-9]+\z/', (string)$maximum)) {
            continue;
        }
        $minimum = (int)$minimum;
        $maximum = (int)$maximum;
        if ($minimum >= 100 && $maximum >= $minimum
            && $amountMinor >= $minimum && $amountMinor <= $maximum) {
            return true;
        }
    }
    throw new ChapaException('The order total is outside the enabled Chapa ETB payment limits.');
}

function chapa_initialize_payment(array $payload, $idempotencyKey, $transport = null, $onPhase = null) {
    if (!is_int($payload['amount'] ?? null) || $payload['amount'] < 100
        || ($payload['currency'] ?? null) !== 'ETB'
        || !is_string($payload['merchant_reference'] ?? null)
        || $payload['merchant_reference'] === ''
        || strlen($payload['merchant_reference']) > 20) {
        throw new ChapaException('The Chapa payment details are invalid.');
    }
    if (is_callable($onPhase)) {
        $onPhase('payment_method_validation');
    }
    chapa_validate_permitted_amount($payload['amount'], $transport);
    if (is_callable($onPhase)) {
        $onPhase('hosted_checkout_initialization');
    }
    if (isset($payload['customer']) && !is_array($payload['customer'])) {
        throw new ChapaException('The Chapa customer details are invalid.');
    }
    $response = chapa_api_request(
        'POST',
        '/v2/payments/hosted',
        $payload,
        $idempotencyKey,
        $transport
    );
    if (!is_array($response['data'] ?? null)
        || !is_string($response['data']['checkout_url'] ?? null)) {
        throw new ChapaException('Chapa could not initialize this payment.');
    }
    $checkoutUrl = chapa_validate_checkout_url($response['data']['checkout_url']);
    $reference = $response['data']['chapa_reference'] ?? chapa_checkout_reference($checkoutUrl);
    if (!is_string($reference) || $reference === '' || strlen($reference) > 255) {
        throw new ChapaException('Chapa returned an invalid payment reference.');
    }
    return [
        'checkout_url' => $checkoutUrl,
        'chapa_reference' => $reference
    ];
}

function chapa_verify_payment($reference, $transport = null) {
    if (!is_string($reference) || $reference === '' || strlen($reference) > 255) {
        throw new ChapaException('The Chapa payment reference is invalid.');
    }
    return chapa_api_request(
        'GET',
        '/v2/payments/' . rawurlencode($reference) . '/verify',
        null,
        null,
        $transport
    );
}

function chapa_validate_verification(array $response, array $attempt) {
    if (($response['status'] ?? null) !== 'success' || !is_array($response['data'] ?? null)) {
        throw new ChapaVerificationException('invalid_response');
    }
    $data = $response['data'];
    $expectedMode = $attempt['mode'] ?? null;
    if (!in_array($expectedMode, ['test', 'live'], true) || chapa_mode() !== $expectedMode) {
        throw new ChapaVerificationException('mode_mismatch');
    }
    if (isset($data['mode'])
        && (!is_string($data['mode']) || $data['mode'] !== $expectedMode)) {
        throw new ChapaVerificationException('mode_mismatch');
    }
    if (!is_string($data['merchant_reference'] ?? null)
        || !hash_equals((string)$attempt['merchant_reference'], $data['merchant_reference'])) {
        throw new ChapaVerificationException('merchant_reference_mismatch');
    }
    try {
        $expectedAmount = chapa_amount_minor((string)($attempt['total_price'] ?? ''));
        $verifiedAmount = chapa_parse_minor_units($data['amount'] ?? null);
        $serviceFee = null;
        if (array_key_exists('service_fee', $data)) {
            $serviceFee = chapa_parse_minor_units($data['service_fee'], 0);
            if ($serviceFee > $verifiedAmount) {
                throw new ChapaVerificationException('amount_mismatch');
            }
        }
    } catch (ChapaException $e) {
        chapa_log_verification_amount_mismatch($data, $attempt);
        throw new ChapaVerificationException('amount_mismatch');
    }
    $merchantAmount = (int)$attempt['amount_minor'];
    $amountMatches = $verifiedAmount === $merchantAmount
        || ($verifiedAmount > $merchantAmount
            && $serviceFee !== null
            && $serviceFee > 0
            && $verifiedAmount - $serviceFee === $merchantAmount);
    if ($expectedAmount !== $merchantAmount || !$amountMatches) {
        chapa_log_verification_amount_mismatch($data, $attempt);
        throw new ChapaVerificationException('amount_mismatch');
    }
    if (($data['currency'] ?? null) !== 'ETB' || ($attempt['currency'] ?? null) !== 'ETB') {
        throw new ChapaVerificationException('currency_mismatch');
    }
    $providerReference = $data['chapa_reference'] ?? null;
    if (!is_string($providerReference) || $providerReference === '' || strlen($providerReference) > 255) {
        throw new ChapaVerificationException('payment_reference_mismatch');
    }
    if (is_string($attempt['chapa_reference'] ?? null)
        && $attempt['chapa_reference'] !== ''
        && !hash_equals($attempt['chapa_reference'], $providerReference)) {
        throw new ChapaVerificationException('payment_reference_mismatch');
    }

    $providerStatus = $data['status'] ?? null;
    $knownStatuses = ['SUCCESS', 'PENDING', 'FAILED', 'CANCELLED', 'INCOMPLETE', 'BLOCKED', 'AUTH_NEEDED'];
    if (!is_string($providerStatus) || !in_array($providerStatus, $knownStatuses, true)) {
        throw new ChapaVerificationException('invalid_payment_status');
    }
    return [
        'status' => $providerStatus,
        'chapa_reference' => $providerReference,
        'merchant_subtotal_minor' => $merchantAmount,
        'provider_amount_minor' => $verifiedAmount,
        'service_fee_minor' => $serviceFee
    ];
}

function chapa_valid_webhook_signature($rawBody, $signature, $secret = null) {
    $secret = $secret ?? (string)getenv('CHAPA_WEBHOOK_SECRET');
    if (!is_string($rawBody)
        || !is_string($signature)
        || !is_string($secret)
        || $secret === ''
        || !preg_match('/\A[a-f0-9]{64}\z/', $signature)) {
        return false;
    }
    return hash_equals(hash_hmac('sha256', $rawBody, $secret), $signature);
}

function chapa_valid_webhook_headers($rawBody, array $headers, $secret = null) {
    foreach ($headers as $name => $signature) {
        $name = strtolower(str_replace('_', '-', preg_replace('/\AHTTP_/', '', (string)$name)));
        if ($name === 'x-chapa-signature' && is_string($signature)) {
            return chapa_valid_webhook_signature($rawBody, $signature, $secret);
        }
    }
    return false;
}

function chapa_webhook_event_status(array $payload) {
    if (($payload['webhook_type'] ?? null) !== 'payment') {
        return null;
    }
    $eventStatuses = [
        'payment.success' => 'success',
        'payment.failed' => 'failed',
        'payment.cancelled' => 'cancelled',
        'payment.incomplete' => 'incomplete',
        'payment.auth_needed' => 'auth_needed',
        'payment.blocked' => 'blocked'
    ];
    $event = $payload['event'] ?? null;
    if (!is_string($event) || !isset($eventStatuses[$event])) {
        return null;
    }
    return ($payload['status'] ?? null) === $eventStatuses[$event] ? $event : null;
}

function chapa_validate_webhook_payment(array $payload, array $attempt) {
    $merchantReference = $payload['merchant_reference'] ?? null;
    $chapaReference = $payload['chapa_reference'] ?? null;
    if ((!is_string($merchantReference) || $merchantReference === '')
        && (!is_string($chapaReference) || $chapaReference === '')) {
        throw new ChapaVerificationException('payment_reference_missing');
    }
    if (isset($payload['mode'])
        && (!is_string($payload['mode'])
            || $payload['mode'] !== ($attempt['mode'] ?? null)
            || $payload['mode'] !== chapa_mode())) {
        throw new ChapaVerificationException('mode_mismatch');
    }
    if (is_string($merchantReference)
        && $merchantReference !== ''
        && !hash_equals((string)$attempt['merchant_reference'], $merchantReference)) {
        throw new ChapaVerificationException('merchant_reference_mismatch');
    }
    if (is_string($chapaReference)
        && $chapaReference !== ''
        && is_string($attempt['chapa_reference'] ?? null)
        && $attempt['chapa_reference'] !== ''
        && !hash_equals($attempt['chapa_reference'], $chapaReference)) {
        throw new ChapaVerificationException('payment_reference_mismatch');
    }
    if (isset($payload['amount'])
        && chapa_parse_minor_units($payload['amount']) !== (int)$attempt['amount_minor']) {
        throw new ChapaVerificationException('amount_mismatch');
    }
    if (isset($payload['currency'])
        && ($payload['currency'] !== 'ETB' || $payload['currency'] !== ($attempt['currency'] ?? null))) {
        throw new ChapaVerificationException('currency_mismatch');
    }
    return true;
}

function chapa_retryable_attempt_status($status) {
    return in_array($status, ['FAILED', 'CANCELLED', 'INCOMPLETE', 'BLOCKED', 'INITIALIZATION_FAILED'], true);
}

function chapa_attempt_reuses_idempotency_key($status) {
    return in_array($status, ['INITIALIZING', 'INITIALIZATION_FAILED', 'PENDING', 'AUTH_NEEDED'], true);
}

function chapa_customer_owns_order($orderUserId, $customerUserId) {
    return (int)$orderUserId > 0 && (int)$orderUserId === (int)$customerUserId;
}

function chapa_order_payment_state($status) {
    switch ($status) {
        case 'SUCCESS':
            return 'Paid';
        case 'FAILED':
        case 'BLOCKED':
            return 'Failed';
        case 'CANCELLED':
            return 'Cancelled';
        case 'INCOMPLETE':
            return 'Incomplete';
        case 'PENDING':
        case 'AUTH_NEEDED':
        default:
            return 'Awaiting Payment';
    }
}

function chapa_attempt_by_id($attemptId) {
    $stmt = db()->prepare(
        'SELECT a.*,o.user_id AS order_user_id,o.payment_method,o.payment_status AS order_payment_status,
                o.total_price
         FROM chapa_payment_attempts a
         JOIN orders o ON o.id=a.order_id
         WHERE a.id=?'
    );
    $stmt->execute([(int)$attemptId]);
    return $stmt->fetch() ?: null;
}

function chapa_attempt_by_reference($reference, $field = 'merchant_reference') {
    if (!in_array($field, ['merchant_reference', 'chapa_reference'], true)) {
        throw new ChapaException('The Chapa payment reference field is invalid.');
    }
    $stmt = db()->prepare(
        'SELECT a.*,o.user_id AS order_user_id,o.payment_method,o.payment_status AS order_payment_status,
                o.total_price
         FROM chapa_payment_attempts a
         JOIN orders o ON o.id=a.order_id
         WHERE a.' . $field . '=?'
    );
    $stmt->execute([$reference]);
    return $stmt->fetch() ?: null;
}

function chapa_start_checkout($orderId, $userId) {
    if (!chapa_checkout_available()) {
        throw new PaymentWorkflowException('Chapa is unavailable. Configure CHAPA_MODE, its matching private key, CHAPA_WEBHOOK_SECRET, and APP_URL.');
    }
    $returnBase = chapa_app_url();
    $attempt = null;
    $order = null;
    $checkoutUrl = null;
    $shouldInitialize = false;
    $mode = chapa_mode();

    try {
        db()->beginTransaction();
        $orderStmt = db()->prepare(
            'SELECT o.*,u.name,u.email
             FROM orders o JOIN users u ON u.id=o.user_id
             WHERE o.id=? FOR UPDATE'
        );
        $orderStmt->execute([(int)$orderId]);
        $order = $orderStmt->fetch();
        if (!$order || !chapa_customer_owns_order($order['user_id'], $userId)) {
            throw new PaymentWorkflowException('Order not found.');
        }
        if ($order['payment_method'] !== 'Chapa') {
            throw new PaymentWorkflowException('This order does not use Chapa.');
        }
        if ($order['payment_status'] === 'Paid') {
            throw new PaymentWorkflowException('This order has already been paid.');
        }
        $amountMinor = chapa_amount_minor((string)$order['total_price']);
        $latestStmt = db()->prepare(
            'SELECT * FROM chapa_payment_attempts WHERE order_id=? ORDER BY id DESC LIMIT 1 FOR UPDATE'
        );
        $latestStmt->execute([(int)$orderId]);
        $latest = $latestStmt->fetch() ?: null;

        if ($latest
            && ((int)$latest['user_id'] !== (int)$userId
                || (int)$latest['amount_minor'] !== $amountMinor
                || $latest['currency'] !== 'ETB')) {
            throw new PaymentWorkflowException('The saved Chapa attempt does not match this order. Contact the store before retrying.');
        }
        if ($latest && $latest['mode'] !== $mode) {
            throw new PaymentWorkflowException('This payment attempt belongs to a different Chapa environment. Contact the store before retrying.');
        }
        if ($latest && chapa_attempt_reuses_idempotency_key($latest['status'])) {
            $checkoutUrl = $latest['checkout_url'];
            if (!$checkoutUrl) {
                $age = time() - strtotime($latest['updated_at']);
                if ($latest['status'] === 'INITIALIZING' && $age < 120) {
                    db()->commit();
                    throw new PaymentWorkflowException('Your payment session is being prepared. Please wait a moment and try again.');
                }
                $reset = db()->prepare(
                    "UPDATE chapa_payment_attempts SET status='INITIALIZING',updated_at=NOW() WHERE id=?"
                );
                $reset->execute([(int)$latest['id']]);
                $latest['status'] = 'INITIALIZING';
                $shouldInitialize = true;
            }
            $attempt = $latest;
        } elseif ($latest && in_array($latest['status'], ['UNKNOWN', 'VERIFICATION_MISMATCH'], true)) {
            throw new PaymentWorkflowException('We cannot safely start another payment until this attempt is verified. Please contact the store.');
        } else {
            $merchantReference = chapa_new_merchant_reference();
            $idempotencyKey = chapa_new_idempotency_key();
            $insert = db()->prepare(
                "INSERT INTO chapa_payment_attempts
                 (order_id,user_id,merchant_reference,idempotency_key,amount_minor,currency,mode,status)
                 VALUES(?,?,?,?,?,'ETB',?,'INITIALIZING')"
            );
            $insert->execute([
                (int)$orderId,
                (int)$userId,
                $merchantReference,
                $idempotencyKey,
                $amountMinor,
                $mode
            ]);
            $attempt = [
                'id' => (int)db()->lastInsertId(),
                'order_id' => (int)$orderId,
                'user_id' => (int)$userId,
                'merchant_reference' => $merchantReference,
                'idempotency_key' => $idempotencyKey,
                'amount_minor' => $amountMinor,
                'currency' => 'ETB',
                'mode' => $mode,
                'status' => 'INITIALIZING',
                'chapa_reference' => null
            ];
            if ($order['payment_status'] !== 'Pending') {
                $resetOrder = db()->prepare(
                    "UPDATE orders SET payment_status='Pending' WHERE id=? AND payment_method='Chapa' AND payment_status<>'Paid'"
                );
                $resetOrder->execute([(int)$orderId]);
            }
            add_payment_audit(
                (int)$orderId,
                $latest ? 'chapa_retry_started' : 'chapa_payment_initiated',
                $order['payment_status'],
                'Pending',
                'customer',
                (int)$userId,
                $merchantReference,
                null,
                ['amount_minor' => $amountMinor, 'currency' => 'ETB', 'mode' => $mode]
            );
            $shouldInitialize = true;
        }
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        if ($e instanceof PaymentWorkflowException) throw $e;
        error_log('Chapa checkout preparation failed.');
        throw new PaymentWorkflowException('Unable to prepare Chapa checkout. Please try again.');
    }

    if ($checkoutUrl) {
        return chapa_validate_checkout_url($checkoutUrl);
    }
    if (!$shouldInitialize || !$attempt || !$order) {
        throw new PaymentWorkflowException('Your payment is still being prepared. Please wait and check the order status.');
    }

    $customer = [];
    $nameParts = preg_split('/\s+/', trim((string)$order['name']), 2) ?: [];
    if (!empty($nameParts[0])) {
        $customer['first_name'] = $nameParts[0];
    }
    if (!empty($nameParts[1])) {
        $customer['last_name'] = $nameParts[1];
    }
    if (is_string($order['email']) && filter_var($order['email'], FILTER_VALIDATE_EMAIL)) {
        $customer['email'] = $order['email'];
    }
    $phoneNumber = chapa_phone_number($order['phone']);
    if ($phoneNumber !== null) {
        $customer['phone_number'] = $phoneNumber;
    }

    $payload = [
        'amount' => (int)$attempt['amount_minor'],
        'currency' => 'ETB',
        'merchant_reference' => $attempt['merchant_reference'],
        'callback_url' => $returnBase . '/chapa_webhook.php',
        'return_url' => $returnBase . '/chapa_return.php?ref=' . rawurlencode($attempt['merchant_reference']),
        'meta' => ['order_id' => (string)(int)$orderId],
        'customization' => ['title' => 'Adey Beauty order #' . (int)$orderId]
    ];
    if ($customer) {
        $payload['customer'] = $customer;
    }

    $failurePhase = 'payment_method_validation';
    try {
        $initialized = chapa_initialize_payment(
            $payload,
            $attempt['idempotency_key'],
            null,
            static function ($phase) use (&$failurePhase) {
                $failurePhase = $phase;
            }
        );
        $failurePhase = 'database_persistence_after_initialization';
        db()->beginTransaction();
        $lock = db()->prepare('SELECT status FROM chapa_payment_attempts WHERE id=? FOR UPDATE');
        $lock->execute([(int)$attempt['id']]);
        $currentStatus = $lock->fetchColumn();
        if ($currentStatus !== 'SUCCESS') {
            $update = db()->prepare(
                "UPDATE chapa_payment_attempts
                 SET status='PENDING',chapa_reference=?,checkout_url=?,updated_at=NOW()
                 WHERE id=? AND status<>'SUCCESS'"
            );
            $update->execute([
                $initialized['chapa_reference'],
                $initialized['checkout_url'],
                (int)$attempt['id']
            ]);
            if ($update->rowCount() === 1) {
                add_payment_audit(
                    (int)$orderId,
                    'chapa_initialized',
                    'Pending',
                    'Pending',
                    'system',
                    null,
                    $attempt['merchant_reference'],
                    null,
                    ['chapa_reference' => $initialized['chapa_reference'], 'mode' => $mode]
                );
            }
        }
        db()->commit();
        return $initialized['checkout_url'];
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        try {
            db()->beginTransaction();
            $update = db()->prepare(
                "UPDATE chapa_payment_attempts SET status='INITIALIZATION_FAILED',updated_at=NOW()
                 WHERE id=? AND status='INITIALIZING'"
            );
            $update->execute([(int)$attempt['id']]);
            if ($update->rowCount() === 1) {
                add_payment_audit(
                    (int)$orderId,
                    'chapa_initialization_failed',
                    'Pending',
                    'Pending',
                    'system',
                    null,
                    $attempt['merchant_reference'],
                    'Chapa initialization was not confirmed.',
                    ['mode' => $mode]
                );
            }
            db()->commit();
        } catch (Throwable $storeError) {
            if (db()->inTransaction()) db()->rollBack();
            error_log('Chapa initialization failure could not be recorded.');
        }
        $failure = 'Chapa payment initialization failed: phase=' . $failurePhase
            . ' exception=' . get_class($e);
        if ($e instanceof ChapaException) {
            $fixedMessages = [
                'Chapa is not configured. Set CHAPA_MODE and its matching private key.',
                'Chapa could not be reached. Please try again.',
                'Chapa returned an invalid response.',
                'Chapa returned an invalid JSON response.',
                'Chapa could not complete the payment request.',
                'Chapa returned invalid payment method limits.',
                'Chapa payments must be at least 100 ETB minor units.',
                'The order total is outside the enabled Chapa ETB payment limits.',
                'The Chapa payment details are invalid.',
                'The Chapa customer details are invalid.',
                'The Chapa payment request could not be prepared.',
                'A persisted Chapa idempotency key is required.',
                'Chapa could not initialize this payment.',
                'Chapa returned an invalid checkout address.',
                'Chapa returned an invalid payment reference.',
                chapa_http_error(400),
                chapa_http_error(401),
                chapa_http_error(403),
                chapa_http_error(404),
                chapa_http_error(409),
                chapa_http_error(429),
                chapa_http_error(500)
            ];
            if (in_array($e->getMessage(), $fixedMessages, true)) {
                $failure .= ' message="' . $e->getMessage() . '"';
            } else {
                $failure .= ' error=unexpected_error';
            }
        } else {
            $failure .= ' error=unexpected_error';
        }
        error_log($failure);
        throw new PaymentWorkflowException('Chapa could not start this payment. You can safely retry the same operation from your order.');
    }
}

function chapa_record_webhook_event($bodyHash, $merchantReference, $eventType, $result) {
    $stmt = db()->prepare(
        'INSERT IGNORE INTO chapa_webhook_events
         (payload_sha256,merchant_reference,event_type,processing_result,processed_at)
         VALUES(?,?,?,?,NOW())'
    );
    $stmt->execute([$bodyHash, $merchantReference, $eventType, $result]);
    return $stmt->rowCount() === 1;
}

function chapa_webhook_event_processed($bodyHash) {
    $stmt = db()->prepare(
        'SELECT processing_result FROM chapa_webhook_events WHERE payload_sha256=?'
    );
    $stmt->execute([$bodyHash]);
    return $stmt->fetchColumn() !== false;
}

function chapa_apply_verification(array $attemptSnapshot, array $rawVerificationResponse, $webhook = null) {
    try {
        db()->beginTransaction();
        $orderLock = db()->prepare(
            'SELECT user_id,payment_status,total_price,payment_method FROM orders WHERE id=? FOR UPDATE'
        );
        $orderLock->execute([(int)$attemptSnapshot['order_id']]);
        $lockedOrder = $orderLock->fetch();
        $lock = db()->prepare('SELECT * FROM chapa_payment_attempts WHERE id=? FOR UPDATE');
        $lock->execute([(int)$attemptSnapshot['id']]);
        $attempt = $lock->fetch();
        if (!$attempt
            || !$lockedOrder
            || (int)$attempt['order_id'] !== (int)$attemptSnapshot['order_id']
            || $lockedOrder['payment_method'] !== 'Chapa'
            || !chapa_customer_owns_order($lockedOrder['user_id'], $attempt['user_id'])
            || !hash_equals($attempt['merchant_reference'], (string)$attemptSnapshot['merchant_reference'])
            || (int)$attempt['amount_minor'] !== (int)$attemptSnapshot['amount_minor']
            || $attempt['mode'] !== $attemptSnapshot['mode']
            || $attempt['currency'] !== 'ETB') {
            throw new PaymentWorkflowException('The Chapa payment attempt could not be matched to its order.');
        }
        $attempt['total_price'] = $lockedOrder['total_price'];
        $normalized = null;
        $verificationError = null;
        try {
            $normalized = chapa_validate_verification($rawVerificationResponse, $attempt);
        } catch (ChapaVerificationException $e) {
            $verificationError = $e->getMessage();
            $normalized = [
                'status' => 'VERIFICATION_MISMATCH',
                'chapa_reference' => $attempt['chapa_reference'] ?? null
            ];
        }
        $amountAuditMetadata = chapa_verification_amount_audit_metadata($rawVerificationResponse, $attempt);
        if (is_array($webhook)) {
            $inserted = chapa_record_webhook_event(
                $webhook['body_hash'],
                $attempt['merchant_reference'],
                $webhook['event_type'],
                'verified'
            );
            if (!$inserted) {
                db()->commit();
                return ['duplicate' => true, 'status' => $attempt['status']];
            }
        }

        $previousAttemptStatus = $attempt['status'];
        $previousOrderStatus = $lockedOrder['payment_status'];
        $terminalSuccessPreserved = $previousAttemptStatus === 'SUCCESS'
            && $normalized['status'] !== 'SUCCESS';
        $newAttemptStatus = $previousAttemptStatus === 'SUCCESS'
            ? 'SUCCESS'
            : $normalized['status'];
        $newOrderStatus = $previousOrderStatus;
        $latest = db()->prepare('SELECT id FROM chapa_payment_attempts WHERE order_id=? ORDER BY id DESC LIMIT 1');
        $latest->execute([(int)$attempt['order_id']]);
        $latestAttemptId = (int)$latest->fetchColumn();

        if ($previousAttemptStatus !== 'SUCCESS') {
            $updateAttempt = db()->prepare(
                "UPDATE chapa_payment_attempts
                 SET status=?,chapa_reference=COALESCE(?,chapa_reference),updated_at=NOW()
                 WHERE id=? AND status<>'SUCCESS'"
            );
            $updateAttempt->execute([
                $newAttemptStatus,
                $normalized['chapa_reference'],
                (int)$attempt['id']
            ]);
        }

        if ($newAttemptStatus === 'SUCCESS') {
            if ($previousOrderStatus !== 'Paid') {
                $paid = db()->prepare(
                    "UPDATE orders SET payment_status='Paid',paid_at=NOW(),transaction_reference=?
                     WHERE id=? AND payment_method='Chapa' AND payment_status<>'Paid'"
                );
                $paid->execute([$attempt['merchant_reference'], (int)$attempt['order_id']]);
                if ($paid->rowCount() === 1) {
                    $newOrderStatus = 'Paid';
                }
            }
        } elseif ($newAttemptStatus !== 'VERIFICATION_MISMATCH'
            && $previousOrderStatus !== 'Paid'
            && $previousOrderStatus !== 'Rejected'
            && $latestAttemptId === (int)$attempt['id']) {
            $newOrderStatus = chapa_order_payment_state($newAttemptStatus);
            if ($newOrderStatus !== $previousOrderStatus) {
                $updateOrder = db()->prepare(
                    'UPDATE orders SET payment_status=? WHERE id=? AND payment_method=\'Chapa\' AND payment_status NOT IN (?,?)'
                );
                $updateOrder->execute([
                    $newOrderStatus,
                    (int)$attempt['order_id'],
                    'Paid',
                    'Rejected'
                ]);
            }
        }

        if ($newAttemptStatus !== $previousAttemptStatus
            || $newOrderStatus !== $previousOrderStatus
            || $terminalSuccessPreserved) {
            if ($terminalSuccessPreserved) {
                $event = 'chapa_terminal_success_preserved';
            } elseif ($newAttemptStatus === 'SUCCESS' && $previousOrderStatus === 'Paid') {
                $event = 'chapa_additional_success';
            } elseif ($newAttemptStatus === 'SUCCESS') {
                $event = 'chapa_verification_succeeded';
            } elseif ($newAttemptStatus === 'VERIFICATION_MISMATCH') {
                $event = 'chapa_verification_mismatch';
            } elseif (in_array($newAttemptStatus, ['FAILED', 'CANCELLED', 'INCOMPLETE', 'BLOCKED'], true)) {
                $event = 'chapa_verification_failed';
            } else {
                $event = 'chapa_verification_pending';
            }
            add_payment_audit(
                (int)$attempt['order_id'],
                $event,
                $previousOrderStatus,
                $newOrderStatus,
                'system',
                null,
                $attempt['merchant_reference'],
                $verificationError,
                [
                    'attempt_id' => (int)$attempt['id'],
                    'attempt_status' => $newAttemptStatus,
                    'reported_status' => $normalized['status'],
                    'amount_minor' => (int)$attempt['amount_minor'],
                    'merchant_subtotal_minor' => $amountAuditMetadata['merchant_subtotal_minor'],
                    'provider_amount_minor' => $amountAuditMetadata['provider_amount_minor'],
                    'service_fee_minor' => $amountAuditMetadata['service_fee_minor'],
                    'currency' => $attempt['currency'],
                    'mode' => $attempt['mode']
                ]
            );
        }
        if (is_array($webhook)) {
            $resultUpdate = db()->prepare(
                'UPDATE chapa_webhook_events SET processing_result=?,processed_at=NOW()
                 WHERE payload_sha256=?'
            );
            $resultUpdate->execute([$newAttemptStatus, $webhook['body_hash']]);
        }
        db()->commit();
        return [
            'duplicate' => false,
            'status' => $newAttemptStatus,
            'order_status' => $newOrderStatus,
            'verification_error' => $verificationError
        ];
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
}
