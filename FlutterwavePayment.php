<?php
/**
 * FlutterwavePayment.php (CORRECTED ENCRYPTION)
 */

require_once __DIR__ . '/FlutterwaveConfig.php';
require_once __DIR__ . '/FlutterwaveLogger.php';

class FlutterwavePayment {

    private $cfg;
    private $log;

    public function __construct() {
        $this->cfg = FlutterwaveConfig::getInstance();
        $this->log = new FlutterwaveLogger($this->cfg);
    }

    public static function getInstance() {
        return new self();
    }

    /**
     * Execute a payment charge with proper 3DES encryption
     */
    public function execute(array $paymentData) {
        // Validate gateway is active
        if (!$this->cfg->isActive()) {
            return $this->fail('Flutterwave payment gateway is not active or not fully configured.');
        }

        // Validate amount
        $amount = round((float)($paymentData['amount'] ?? 0), 2);
        $currency = strtoupper(trim($paymentData['vCurrency'] ?? $this->cfg->defaultCurrency));

        $limitErr = $this->validateAmount($amount);
        if ($limitErr) {
            return $this->fail($limitErr);
        }

        // Build metadata
        $meta = [];
        if (!empty($paymentData['iMemberId'])) {
            $meta['iMemberId'] = $paymentData['iMemberId'];
        }
        if (!empty($paymentData['UserType'])) {
            $meta['UserType'] = $paymentData['UserType'];
        }
        if (!empty($paymentData['iOrderId'])) {
            $meta['iOrderId'] = $paymentData['iOrderId'];
        }
        if (!empty($paymentData['iTripId'])) {
            $meta['iTripId'] = $paymentData['iTripId'];
        }
        if (!empty($paymentData['PAGE_TYPE'])) {
            $meta['PAGE_TYPE'] = $paymentData['PAGE_TYPE'];
        }

        $txRef = 'tx-' . time() . '-' . mt_rand(1000, 9999);
        $description = $paymentData['description'] ?? 'Payment';

        // Build payload
        $payload = [
            'tx_ref' => $txRef,
            'amount' => number_format($amount, 2, '.', ''),
            'currency' => $currency,
            'narration' => $description,
            'meta' => $meta,
            'customer' => $this->buildCustomer($paymentData),
            'payment_options' => $this->cfg->enabledPaymentOptions(),
        ];

        // Log request
        $this->log->info('execute', [
            'tx_ref' => $txRef,
            'amount' => $amount,
            'currency' => $currency,
        ]);

        // ====================================================================
        // ENCRYPTION: 3DES-24 - CORRECTED METHOD
        // ====================================================================
        $payload_json = json_encode($payload);
        file_put_contents(__DIR__ . '/payment_errors.log', "Payload JSON: $payload_json\n", FILE_APPEND);
        
        $encrypted_payload = $this->encryptPayload($payload_json);

        if (!$encrypted_payload) {
            return $this->fail('Failed to encrypt payload');
        }

        file_put_contents(__DIR__ . '/payment_errors.log', "Encrypted payload: " . substr($encrypted_payload, 0, 50) . "...\n", FILE_APPEND);

        // Send request with encrypted payload
        $endpoint = 'https://api.flutterwave.com/v3/charges?type=card';
        $resp = $this->requestEncrypted($endpoint, $encrypted_payload);
        
        return $this->handleChargeResponse($resp, $paymentData);
    }

    /**
     * Verify a transaction
     */
    public function verifyTransaction($transactionId) {
        if (empty($transactionId)) {
            return $this->fail('transactionId is required.');
        }

        $url = "https://api.flutterwave.com/v3/transactions/{$transactionId}/verify";
        $resp = $this->request('GET', $url);

        if ($resp['http_code'] >= 200 && $resp['http_code'] < 300 && ($resp['body']['status'] ?? '') === 'success') {
            $data = $resp['body']['data'] ?? [];
            $status = $data['status'] ?? 'unknown';

            if (in_array($status, ['successful', 'completed'], true)) {
                return [
                    'Action' => '1',
                    'tPaymentTransactionId' => $data['id'] ?? $transactionId,
                    'amount' => $data['amount'] ?? null,
                    'currency' => $data['currency'] ?? null,
                    'status' => $status,
                    'message' => 'success',
                    'USER_APP_PAYMENT_METHOD' => 'Flutterwave',
                ];
            }

            return $this->fail($data['processor_response'] ?? 'Verification failed');
        }

        return $this->fail($resp['body']['message'] ?? 'Verification API error');
    }

    /**
     * Refund a payment
     */
    public function refundPayment(array $paymentData) {
        if (!$this->cfg->isActive()) {
            return $this->fail('Flutterwave payment gateway is not active.');
        }

        if (!$this->cfg->autoRefundEnabled) {
            return $this->fail('Auto-refund is disabled in payment configuration.');
        }

        $txId = $paymentData['tPaymentTransactionId'] ?? '';
        if (empty($txId)) {
            return $this->fail('tPaymentTransactionId is required.');
        }

        $body = ['id' => $txId];
        if (!empty($paymentData['amount'])) {
            $body['amount'] = number_format(round((float)$paymentData['amount'], 2), 2, '.', '');
        }

        $url = "https://api.flutterwave.com/v3/transactions/{$txId}/refund";
        $resp = $this->request('POST', $url, $body);

        $this->log->info('refund', ['txId' => $txId]);
        return $this->handleSimpleResponse($resp, $txId);
    }

    /**
     * Capture an authorized payment
     */
    public function capturePayment(array $paymentData) {
        if (!$this->cfg->isActive()) {
            return $this->fail('Flutterwave payment gateway is not active.');
        }

        $chargeId = $paymentData['iAuthorizePaymentId'] ?? '';
        if (empty($chargeId)) {
            return $this->fail('iAuthorizePaymentId is required.');
        }

        $body = [];
        if (!empty($paymentData['amount'])) {
            $body['amount'] = number_format(round((float)$paymentData['amount'], 2), 2, '.', '');
        }

        $url = "https://api.flutterwave.com/v3/charges/{$chargeId}/capture";
        $resp = $this->request('POST', $url, $body);

        $this->log->info('capture', ['chargeId' => $chargeId]);
        return $this->handleSimpleResponse($resp, $chargeId);
    }

    /**
     * Void an authorized payment
     */
    public function cancelAuthorizedPayment(array $paymentData) {
        if (!$this->cfg->isActive()) {
            return $this->fail('Flutterwave payment gateway is not active.');
        }

        $chargeId = $paymentData['iAuthorizePaymentId'] ?? '';
        if (empty($chargeId)) {
            return $this->fail('iAuthorizePaymentId is required.');
        }

        $url = "https://api.flutterwave.com/v3/charges/{$chargeId}/void";
        $resp = $this->request('POST', $url, []);

        $this->log->info('void', ['chargeId' => $chargeId]);
        return $this->handleSimpleResponse($resp, $chargeId);
    }

    // ========================================================================
    // PRIVATE HELPERS
    // ========================================================================

    /**
     * Encrypt payload using Flutterwave's 3DES method
     * The encryption key MUST be the last 24 characters of the secret key
     */
    private function encryptPayload($payload_json) {
        $secret_key = $this->cfg->secretKey;

        if (empty($secret_key)) {
            file_put_contents(__DIR__ . '/payment_errors.log', "ERROR: No secret key found\n", FILE_APPEND);
            return false;
        }

        try {
            file_put_contents(__DIR__ . '/payment_errors.log', "Secret Key (first 20 chars): " . substr($secret_key, 0, 20) . "...\n", FILE_APPEND);
            file_put_contents(__DIR__ . '/payment_errors.log', "Secret Key Length: " . strlen($secret_key) . "\n", FILE_APPEND);

            // Method 1: Use last 24 characters of secret key
            $encryption_key = substr($secret_key, -24);
            file_put_contents(__DIR__ . '/payment_errors.log', "Derived Encryption Key (24 chars): $encryption_key\n", FILE_APPEND);

            // Use 3DES encryption
            $cipher = 'des-ede3-cbc';
            $iv = '';  // Empty IV for compatibility with Flutterwave
            
            $encrypted = openssl_encrypt(
                $payload_json,
                $cipher,
                $encryption_key,
                OPENSSL_RAW_DATA,
                $iv
            );

            if ($encrypted === false) {
                file_put_contents(__DIR__ . '/payment_errors.log', "OpenSSL encrypt error: " . openssl_error_string() . "\n", FILE_APPEND);
                return false;
            }

            // Base64 encode
            $encoded = base64_encode($encrypted);
            file_put_contents(__DIR__ . '/payment_errors.log', "Encryption successful. Encoded length: " . strlen($encoded) . "\n", FILE_APPEND);
            
            return $encoded;
        } catch (Exception $e) {
            file_put_contents(__DIR__ . '/payment_errors.log', "Encryption exception: " . $e->getMessage() . "\n", FILE_APPEND);
            return false;
        }
    }

    /**
     * Make request with encrypted payload
     */
    private function requestEncrypted($url, $encrypted_payload) {
        $attempts = max(1, $this->cfg->retryAttempts);
        $timeout = max(5, $this->cfg->apiTimeout);
        $lastResult = ['http_code' => 0, 'body' => [], 'error' => ''];

        for ($i = 0; $i < $attempts; $i++) {
            file_put_contents(__DIR__ . '/payment_errors.log', "Request attempt " . ($i + 1) . " to: $url\n", FILE_APPEND);
            
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'Authorization: Bearer ' . $this->cfg->secretKey,
                ],
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode([
                    'client' => $encrypted_payload
                ])
            ]);

            $raw = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr = curl_error($ch);
            curl_close($ch);

            file_put_contents(__DIR__ . '/payment_errors.log', "HTTP Code: $httpCode\n", FILE_APPEND);
            file_put_contents(__DIR__ . '/payment_errors.log', "Response: $raw\n", FILE_APPEND);

            if ($raw === false) {
                file_put_contents(__DIR__ . '/payment_errors.log', "cURL error: $curlErr\n", FILE_APPEND);
                $lastResult = ['http_code' => 0, 'body' => [], 'error' => $curlErr];
                usleep(500000);
                continue;
            }

            $decoded = json_decode($raw, true) ?? [];
            $lastResult = ['http_code' => $httpCode, 'body' => $decoded, 'error' => ''];

            // Only retry on server errors
            if ($httpCode < 500) break;

            usleep(500000);
        }

        return $lastResult;
    }

    private function buildCustomer(array $pd) {
        $customer = [];
        if (!empty($pd['customer_email'])) {
            $customer['email'] = $pd['customer_email'];
        }
        if (!empty($pd['customer_name'])) {
            $customer['name'] = $pd['customer_name'];
        }
        if (!empty($pd['customer_phone'])) {
            $customer['phonenumber'] = $pd['customer_phone'];
        }
        return $customer;
    }

    private function validateAmount($amount) {
        if ($amount <= 0) {
            return 'Payment amount must be greater than zero.';
        }
        if ($amount < $this->cfg->minTransactionAmount) {
            return "Amount is below the minimum allowed ({$this->cfg->minTransactionAmount}).";
        }
        if ($amount > $this->cfg->maxTransactionAmount) {
            return "Amount exceeds the maximum allowed ({$this->cfg->maxTransactionAmount}).";
        }
        return null;
    }

    private function handleChargeResponse(array $resp, array $pd) {
        $http = $resp['http_code'];
        $body = $resp['body'];

        if ($http >= 200 && $http < 300 && ($body['status'] ?? '') === 'success') {
            $data = $body['data'] ?? [];
            $status = $data['status'] ?? null;

            // Check for 3DS redirect
            if (!empty($data['auth_url'])) {
                return [
                    'Action' => '1',
                    'AUTHENTICATION_REQUIRED' => 'Yes',
                    'AUTHENTICATION_URL' => $data['auth_url'],
                ];
            }

            // Charge succeeded
            if (in_array($status, ['successful', 'authorized', 'pending'], true)) {
                $result = [
                    'Action' => '1',
                    'tPaymentTransactionId' => $data['id'] ?? ($data['flw_ref'] ?? null),
                    'message' => 'success',
                    'USER_APP_PAYMENT_METHOD' => 'Flutterwave',
                    'tx_ref' => $data['tx_ref'] ?? null,
                    'flw_ref' => $data['flw_ref'] ?? null,
                ];

                // Extract card details
                $cardInfo = $data['card'] ?? ($data['authorization'] ?? []);
                if (!empty($cardInfo)) {
                    $result['vCardBrand'] = $cardInfo['brand'] ?? ($cardInfo['card_type'] ?? null);
                    $result['last4digits'] = $cardInfo['last_4digits'] ?? ($cardInfo['last4'] ?? null);
                }

                $this->log->info('charge_success', ['id' => $result['tPaymentTransactionId']]);
                return $result;
            }

            // Charge failed
            $msg = $data['processor_response'] ?? ($body['message'] ?? 'Payment failed');
            $this->log->error('charge_failed', ['status' => $status, 'msg' => $msg]);
            return $this->fail($msg, $status ?? 'failed');
        }

        $errMsg = $body['message'] ?? 'API request failed';
        $this->log->error('api_error', ['http' => $http, 'msg' => $errMsg]);
        return $this->fail($errMsg);
    }

    private function handleSimpleResponse(array $resp, $fallbackId) {
        $http = $resp['http_code'];
        $body = $resp['body'];

        if ($http >= 200 && $http < 300 && ($body['status'] ?? '') === 'success') {
            $data = $body['data'] ?? [];
            return [
                'Action' => '1',
                'tPaymentTransactionId' => $data['id'] ?? ($data['flw_ref'] ?? $fallbackId),
                'message' => 'success',
                'USER_APP_PAYMENT_METHOD' => 'Flutterwave',
            ];
        }

        return $this->fail($body['message'] ?? 'Operation failed');
    }

    private function request($method, $url, $body = []) {
        $attempts = max(1, $this->cfg->retryAttempts);
        $timeout = max(5, $this->cfg->apiTimeout);
        $lastResult = ['http_code' => 0, 'body' => [], 'error' => ''];

        for ($i = 0; $i < $attempts; $i++) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'Authorization: Bearer ' . $this->cfg->secretKey,
                ],
            ]);

            if ($method === 'POST') {
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(
                    array_filter($body, function($v) { return $v !== null && $v !== ''; })
                ));
            }

            $raw = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr = curl_error($ch);
            curl_close($ch);

            if ($raw === false) {
                $lastResult = ['http_code' => 0, 'body' => [], 'error' => $curlErr];
                usleep(500000);
                continue;
            }

            $decoded = json_decode($raw, true) ?? [];
            $lastResult = ['http_code' => $httpCode, 'body' => $decoded, 'error' => ''];

            // Only retry on server errors
            if ($httpCode < 500) break;

            usleep(500000);
        }

        return $lastResult;
    }

    private function fail($message, $status = 'failed') {
        return [
            'Action' => '0',
            'status' => $status,
            'message' => $message,
        ];
    }
}
?>