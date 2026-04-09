<?php
/**
 * FlutterwaveConfig.php (CORRECTED)
 */

class FlutterwaveConfig {
    public $status;
    public $environment;
    public $publicKey;
    public $secretKey;
    public $encryptionKey;
    public $minTransactionAmount = 1;
    public $maxTransactionAmount = 999999;
    public $defaultCurrency = 'USD';
    public $autoRefundEnabled = false;
    public $retryAttempts = 3;
    public $apiTimeout = 30;
    public $mobileMoneyyEnabled = true;

    private static $instance = null;

    private function __construct() {
        $this->loadConfig();
    }

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function loadConfig() {
        global $obj;

        // Get all configuration values
        $configs = [];
        $result = $obj->MySQLSelect("SELECT vName, vValue FROM configurations_payment WHERE vName LIKE 'FLUTTERWAVE%'");
        
        foreach ($result as $row) {
            $configs[$row['vName']] = $row['vValue'];
        }

        // Determine environment (Test/Live)
        $environment = $configs['SYSTEM_PAYMENT_ENVIRONMENT'] ?? 'Test';
        $this->environment = $environment;

        // Load keys based on environment
        if ($environment === 'Live' || $environment === 'live') {
            $this->publicKey = $configs['FLUTTERWAVE_PUBLIC_KEY_LIVE'] ?? '';
            $this->secretKey = $configs['FLUTTERWAVE_SECRET_KEY_LIVE'] ?? '';
            $this->encryptionKey = $configs['FLUTTERWAVE_ENCRYPTION_KEY_LIVE'] ?? '';
        } else {
            $this->publicKey = $configs['FLUTTERWAVE_PUBLIC_KEY_SANDBOX'] ?? '';
            $this->secretKey = $configs['FLUTTERWAVE_SECRET_KEY_SANDBOX'] ?? '';
            $this->encryptionKey = $configs['FLUTTERWAVE_ENCRYPTION_KEY_SANDBOX'] ?? '';
        }

        // If encryption key is not properly set, derive it from secret key
        if (empty($this->encryptionKey) || strlen($this->encryptionKey) < 24) {
            $this->encryptionKey = $this->deriveEncryptionKey($this->secretKey);
        }

        $this->status = $configs['FLUTTERWAVE_STATUS'] ?? 'Inactive';
        
        // Min/Max amounts
        if (!empty($configs['FLUTTERWAVE_MIN_AMOUNT'])) {
            $this->minTransactionAmount = (float)$configs['FLUTTERWAVE_MIN_AMOUNT'];
        }
        if (!empty($configs['FLUTTERWAVE_MAX_AMOUNT'])) {
            $this->maxTransactionAmount = (float)$configs['FLUTTERWAVE_MAX_AMOUNT'];
        }

        $this->autoRefundEnabled = ($configs['FLUTTERWAVE_AUTO_REFUND'] ?? 'No') === 'Yes';
    }

    /**
     * Derive 24-character encryption key from secret key
     * Flutterwave format: FLWSECK_TEST-XXXXXXXXXXXXXXXXXXX-X
     * We need: the 24 chars between first dash and last dash
     */
    private function deriveEncryptionKey($secretKey) {
        if (empty($secretKey)) {
            return '';
        }

        // Remove prefix and suffix
        // Format: FLWSECK_TEST-[24chars]-X
        $parts = explode('-', $secretKey);
        
        if (count($parts) >= 3) {
            // The encryption key is the middle part
            return $parts[1];
        }

        // Fallback: use last 24 chars
        $trimmed = trim($secretKey, '-X ');
        return substr($trimmed, -24);
    }

    public function isActive() {
        return $this->status === 'Active' && 
               !empty($this->publicKey) && 
               !empty($this->secretKey) && 
               !empty($this->encryptionKey) &&
               strlen($this->encryptionKey) >= 24;
    }

    public function enabledPaymentOptions() {
        return [
            'card',
            'account',
            'ussd',
            'qr',
            'mobilemoneyghana',
            'mobilemoneyrwanda',
            'mobilemoneyug',
            'mobilemoneytanzania',
            'mobilemoneyfranco'
        ];
    }
}
?>