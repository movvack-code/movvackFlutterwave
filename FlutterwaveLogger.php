<?php
/**
 * FlutterwaveLogger.php (ENHANCED)
 * Lightweight file logger with database logging support
 * 
 * Place in: assets/libraries/webview/flutterwave/FlutterwaveLogger.php
 */

require_once __DIR__ . '/FlutterwaveConfig.php';
require_once __DIR__ . '/db-connection.php';

class FlutterwaveLogger {

    private $cfg;
    private $logFile;
    private $db;

    public function __construct(FlutterwaveConfig $cfg = null) {
        $this->cfg = $cfg ?? FlutterwaveConfig::getInstance();
        $this->logFile = dirname(__DIR__, 3) . '/logs/flutterwave.log';
        
        try {
            $this->db = FlutterwaveDB::getInstance()->getConnection();
        } catch (Exception $e) {
            error_log('[FlutterwaveLogger] DB init error: ' . $e->getMessage());
        }
    }

    public function info($action, $context = []) {
        if (!$this->cfg->loggingEnabled) return;
        $this->write('INFO', $action, $context);
    }

    public function error($action, $context = []) {
        $this->write('ERROR', $action, $context);
    }

    public function debug($action, $context = []) {
        if ($this->cfg->loggingEnabled) {
            $this->write('DEBUG', $action, $context);
        }
    }

    private function write($level, $action, $context) {
        // Strip sensitive fields unless allowed
        if (!$this->cfg->logSensitiveData) {
            $context = $this->stripSensitive($context);
        }

        $entry = sprintf(
            "[%s] [%s] [%s] [env:%s] %s\n",
            date('Y-m-d H:i:s'),
            $level,
            $action,
            $this->cfg->environment,
            json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );

        // Write to file
        $this->writeToFile($entry);

        // Write to database (for critical errors)
        if ($level === 'ERROR') {
            $this->writeToDatabase($level, $action, $context);
        }
    }

    private function writeToFile($entry) {
        try {
            $dir = dirname($this->logFile);
            if (!is_dir($dir)) {
                @mkdir($dir, 0750, true);
            }
            @file_put_contents($this->logFile, $entry, FILE_APPEND | LOCK_EX);
        } catch (Exception $e) {
            error_log('[FlutterwaveLogger] File write error: ' . $e->getMessage());
        }
    }

    private function writeToDatabase($level, $action, $context) {
        if (!$this->db) return;

        try {
            $contextJson = json_encode($context);
            $query = "INSERT INTO `flutterwave_logs` (`level`, `action`, `context`, `created_at`) 
                     VALUES (?, ?, ?, NOW())";
            
            $stmt = $this->db->prepare($query);
            if ($stmt) {
                $stmt->bind_param('sss', $level, $action, $contextJson);
                $stmt->execute();
                $stmt->close();
            }
        } catch (Exception $e) {
            error_log('[FlutterwaveLogger] DB write error: ' . $e->getMessage());
        }
    }

    private function stripSensitive($context) {
        $sensitive = ['card_number', 'cvv', 'pin', 'otp', 'authorization_code', 'tCardToken', 'secretKey', 'publicKey'];
        foreach ($sensitive as $key) {
            if (array_key_exists($key, $context)) {
                $context[$key] = '***REDACTED***';
            }
        }
        return $context;
    }
}
?>