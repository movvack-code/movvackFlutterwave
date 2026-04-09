<?php
/**
 * index_sdk.php - FLUTTERWAVE PAYMENT PROCESSOR
 * Supports: WALLET_MONEY_ADD, RIDE_TIP_COLLECT, ORDER_TIP_COLLECT, GIFT_CARD_PAYMENT
 * Place in: /home/movvack/public_html/assets/libraries/webview/flutterwave/index_sdk.php
 */

ob_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/payment_errors.log');
ini_set('display_startup_errors', 1);

// Create log file if it doesn't exist
if (!file_exists(__DIR__ . '/payment_errors.log')) {
    touch(__DIR__ . '/payment_errors.log');
}

$log_file = __DIR__ . '/payment_errors.log';

// Log start
file_put_contents($log_file, "\n\n" . str_repeat("=", 80) . "\n", FILE_APPEND);
file_put_contents($log_file, "NEW REQUEST - " . date('Y-m-d H:i:s') . "\n", FILE_APPEND);
file_put_contents($log_file, "URL: " . $_SERVER['REQUEST_URI'] . "\n", FILE_APPEND);
file_put_contents($log_file, "Params: " . json_encode($_REQUEST) . "\n", FILE_APPEND);
file_put_contents($log_file, str_repeat("=", 80) . "\n", FILE_APPEND);

try {
    // ========================================================================
    // STEP 1: FIND CORRECT PATHS
    // ========================================================================
    file_put_contents($log_file, "\n[STEP 1] Finding correct paths...\n", FILE_APPEND);
    
    $base_path = __DIR__;
    $public_html = dirname(dirname(dirname(dirname($base_path))));
    
    file_put_contents($log_file, "  Base path: $base_path\n", FILE_APPEND);
    file_put_contents($log_file, "  Public HTML: $public_html\n", FILE_APPEND);

    // ========================================================================
    // STEP 2: INCLUDE COMMON.PHP
    // ========================================================================
    file_put_contents($log_file, "\n[STEP 2] Including common.php...\n", FILE_APPEND);
    
    $common_file = $public_html . '/common.php';
    
    if (!file_exists($common_file)) {
        file_put_contents($log_file, "  ✗ ERROR: common.php not found at: $common_file\n", FILE_APPEND);
        throw new Exception("common.php not found at: $common_file");
    }
    
    include_once $common_file;
    file_put_contents($log_file, "  ✓ common.php loaded successfully\n", FILE_APPEND);

    // ========================================================================
    // STEP 3: INCLUDE INIT.PHP
    // ========================================================================
    file_put_contents($log_file, "\n[STEP 3] Including init.php...\n", FILE_APPEND);
    
    $init_file = __DIR__ . '/init.php';
    
    if (!file_exists($init_file)) {
        file_put_contents($log_file, "  ✗ ERROR: init.php not found at: $init_file\n", FILE_APPEND);
        throw new Exception("init.php not found at: $init_file");
    }
    
    require_once $init_file;
    file_put_contents($log_file, "  ✓ init.php loaded successfully\n", FILE_APPEND);

    // ========================================================================
    // STEP 4: INCLUDE DATAHELPER
    // ========================================================================
    file_put_contents($log_file, "\n[STEP 4] Including DataHelper...\n", FILE_APPEND);
    
    global $dataHelperObj;
    $datahelper_file = $public_html . '/DataHelper.php';
    
    if(empty($dataHelperObj)) {
        if (!file_exists($datahelper_file)) {
            file_put_contents($log_file, "  ⚠ WARNING: DataHelper.php not found at: $datahelper_file\n", FILE_APPEND);
        } else {
            include_once $datahelper_file;
            $dataHelperObj = new DataHelper();
            file_put_contents($log_file, "  ✓ DataHelper loaded successfully\n", FILE_APPEND);
        }
    }

    // ========================================================================
    // STEP 5: EXTRACT REQUEST PARAMETERS
    // ========================================================================
    file_put_contents($log_file, "\n[STEP 5] Extracting request parameters...\n", FILE_APPEND);
    
    $UserType = $_REQUEST["UserType"] ?? $_REQUEST["GeneralUserType"] ?? '';
    $iUserId = $_REQUEST["iUserId"] ?? $_REQUEST["GeneralMemberId"] ?? '';
    $iServiceId = $_REQUEST["iServiceId"] ?? '';
    $SYSTEM_TYPE = $_REQUEST["SYSTEM_TYPE"] ?? 'APP';
    $page_type = $_REQUEST["PAGE_TYPE"] ?? '';

    $tSessionId = isset($_REQUEST['tSessionId']) ? trim($_REQUEST['tSessionId']) : '';
    $GeneralMemberId = isset($_REQUEST['GeneralMemberId']) ? trim($_REQUEST['GeneralMemberId']) : '';
    $GeneralUserType = isset($_REQUEST['GeneralUserType']) ? trim($_REQUEST['GeneralUserType']) : '';

    $AMOUNT = isset($_REQUEST["AMOUNT"]) ? (float)$_REQUEST["AMOUNT"] : 1;
    $currency = isset($_REQUEST["currencyCode"]) ? $_REQUEST["currencyCode"] : 'USD';
    $iOrderId = isset($_REQUEST["iOrderId"]) ? $_REQUEST["iOrderId"] : '';
    $iTripId = isset($_REQUEST["iTripId"]) ? $_REQUEST["iTripId"] : '0';

    file_put_contents($log_file, "  PageType: $page_type\n", FILE_APPEND);
    file_put_contents($log_file, "  GeneralMemberId: $GeneralMemberId\n", FILE_APPEND);
    file_put_contents($log_file, "  GeneralUserType: $GeneralUserType\n", FILE_APPEND);
    file_put_contents($log_file, "  Amount: $AMOUNT\n", FILE_APPEND);
    file_put_contents($log_file, "  Session ID: " . substr($tSessionId, 0, 20) . "...\n", FILE_APPEND);

    // ========================================================================
    // STEP 6: VALIDATE SESSION
    // ========================================================================
    file_put_contents($log_file, "\n[STEP 6] Validating session...\n", FILE_APPEND);
    
    if ($tSessionId == "" || $GeneralMemberId == "" || $GeneralUserType == "") {
        file_put_contents($log_file, "  ✗ SESSION VALIDATION FAILED\n", FILE_APPEND);
        file_put_contents($log_file, "    tSessionId empty: " . ($tSessionId == "" ? "YES" : "NO") . "\n", FILE_APPEND);
        file_put_contents($log_file, "    GeneralMemberId empty: " . ($GeneralMemberId == "" ? "YES" : "NO") . "\n", FILE_APPEND);
        file_put_contents($log_file, "    GeneralUserType empty: " . ($GeneralUserType == "" ? "YES" : "NO") . "\n", FILE_APPEND);
        
        ob_end_clean();
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['Action' => '0', 'message' => 'SESSION_OUT']);
        exit;
    }

    file_put_contents($log_file, "  ✓ Session validation passed\n", FILE_APPEND);

    // ========================================================================
    // STEP 7: FETCH USER DATA
    // ========================================================================
    file_put_contents($log_file, "\n[STEP 7] Fetching user data...\n", FILE_APPEND);
    
    if ($GeneralUserType == "Hotel" || $GeneralUserType == "Kiosk") {
        $userData = get_value("hotel", "iHotelId as iMemberId, tSessionId, vName, vEmail, vCountry, vCurrencyPassenger as userCurrency, vLang", "iHotelId", $GeneralMemberId);
        $dbUserType = "Hotel";
        file_put_contents($log_file, "  User Type: Hotel/Kiosk\n", FILE_APPEND);
    } elseif ($GeneralUserType == "Driver") {
        $userData = get_value("register_driver", "iDriverId as iMemberId, tSessionId, vName, vEmail, vCountry, vCurrencyDriver as userCurrency, vLang", "iDriverId", $GeneralMemberId);
        $dbUserType = "Driver";
        file_put_contents($log_file, "  User Type: Driver\n", FILE_APPEND);
    } else {
        $userData = get_value("register_user", "iUserId as iMemberId, tSessionId, vName, vEmail, vCountry, vCurrencyPassenger as userCurrency, vLang", "iUserId", $GeneralMemberId);
        $dbUserType = "Passenger";
        file_put_contents($log_file, "  User Type: Passenger\n", FILE_APPEND);
    }
    
    file_put_contents($log_file, "  User data found: " . (count($userData) > 0 ? "YES" : "NO") . "\n", FILE_APPEND);

    if (empty($userData)) {
        file_put_contents($log_file, "  ✗ User data is empty\n", FILE_APPEND);
        ob_end_clean();
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['Action' => '0', 'message' => 'USER_NOT_FOUND']);
        exit;
    }

    // Check session match
    if ($userData[0]['tSessionId'] != $tSessionId) {
        file_put_contents($log_file, "  ✗ Session ID mismatch\n", FILE_APPEND);
        file_put_contents($log_file, "    Expected: " . substr($userData[0]['tSessionId'], 0, 20) . "...\n", FILE_APPEND);
        file_put_contents($log_file, "    Provided: " . substr($tSessionId, 0, 20) . "...\n", FILE_APPEND);
        ob_end_clean();
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['Action' => '0', 'message' => 'SESSION_MISMATCH']);
        exit;
    }

    file_put_contents($log_file, "  ✓ User validation passed\n", FILE_APPEND);

    // ========================================================================
    // STEP 8: GET LANGUAGE LABELS
    // ========================================================================
    file_put_contents($log_file, "\n[STEP 8] Getting language labels...\n", FILE_APPEND);
    
    $vLang = $userData[0]['vLang'] ?: 'en';
    file_put_contents($log_file, "  Language: $vLang\n", FILE_APPEND);
    
    if (isset($LANG_OBJ)) {
        $languageLabelsArr = $LANG_OBJ->FetchLanguageLabels($vLang, "1", $iServiceId);
        file_put_contents($log_file, "  ✓ Language labels fetched\n", FILE_APPEND);
    } else {
        file_put_contents($log_file, "  ⚠ LANG_OBJ not available\n", FILE_APPEND);
        $languageLabelsArr = [];
    }

    $userCurrency = $userData[0]['userCurrency'];
    $vCountry = $userData[0]['vCountry'];
    file_put_contents($log_file, "  User Currency: $userCurrency\n", FILE_APPEND);

    // ========================================================================
    // STEP 9: DETERMINE PAYMENT DESCRIPTION
    // ========================================================================
    file_put_contents($log_file, "\n[STEP 9] Determining payment description...\n", FILE_APPEND);
    
    $description = 'Payment';

    switch ($page_type) {
        case "WALLET_MONEY_ADD":
            $description = "Added money to wallet";
            break;
        
        case "RIDE_TIP_COLLECT":
            $vRideNo = get_value('trips', 'vRideNo', 'iTripId', $iTripId, '', 'true');
            $description = "#LBL_DEBITED_BOOKING#" . ($vRideNo[0]['vRideNo'] ?? $iTripId);
            break;
        
        case "ORDER_TIP_COLLECT":
            $orderData = get_value('orders', 'vOrderNo', 'iOrderId', $iOrderId);
            $vOrderNo = $orderData[0]['vOrderNo'] ?? '';
            $description = '#LBL_DEBITED_TIP_AMOUNT_TXT#' . " - " . $vOrderNo;
            break;
        
        case "GIFT_CARD_PAYMENT":
            $description = "Gift Card Payment";
            break;
        
        case "AUTHORIZE_TRIP_AMOUNT":
            $description = "Authorized amount for Ride Booking";
            break;
    }

    file_put_contents($log_file, "  Description: $description\n", FILE_APPEND);

    // ========================================================================
    // STEP 10: GET CURRENCY DATA
    // ========================================================================
    file_put_contents($log_file, "\n[STEP 10] Getting currency data...\n", FILE_APPEND);
    
    $currencySql = "SELECT * FROM currency WHERE vName = '" . addslashes($userCurrency) . "'";
    $currencyData = $obj->MySQLSelect($currencySql);
    
    if (empty($currencyData)) {
        file_put_contents($log_file, "  User currency not found, using default\n", FILE_APPEND);
        $currencySql = "SELECT * FROM currency WHERE eDefault = 'Yes'";
        $currencyData = $obj->MySQLSelect($currencySql);
    }
    
    file_put_contents($log_file, "  ✓ Currency data retrieved\n", FILE_APPEND);

    $ccode = $currencyData[0]['vSymbol'] ?? 'GHS';
    $userCurrencyRatio = $currencyData[0]['Ratio'] ?? 1;

    file_put_contents($log_file, "  Currency Symbol: $ccode\n", FILE_APPEND);
    file_put_contents($log_file, "  User Currency Ratio: $userCurrencyRatio\n", FILE_APPEND);

    // ========================================================================
    // STEP 11: GET DEFAULT CURRENCY
    // ========================================================================
    file_put_contents($log_file, "\n[STEP 11] Getting default currency...\n", FILE_APPEND);
    
    $DefaultCurrencyData = get_value('currency', 'vName, Ratio', 'eDefault', 'Yes');
    $currencyCode = $DefaultCurrencyData[0]['vName'] ?? 'USD';
    $currencyratio = $DefaultCurrencyData[0]['Ratio'] ?? 1;

    file_put_contents($log_file, "  Default Currency: $currencyCode\n", FILE_APPEND);
    file_put_contents($log_file, "  Default Currency Ratio: $currencyratio\n", FILE_APPEND);

    // ========================================================================
    // STEP 12: CURRENCY CONVERSION FOR WALLET_MONEY_ADD
    // ========================================================================
    file_put_contents($log_file, "\n[STEP 12] Checking currency conversion...\n", FILE_APPEND);
    
    if ($page_type == "WALLET_MONEY_ADD" || $page_type == "RIDE_TIP_COLLECT" || $page_type == "ORDER_TIP_COLLECT") {
        file_put_contents($log_file, "  Converting currency for: $page_type\n", FILE_APPEND);
        file_put_contents($log_file, "  Original Amount: $AMOUNT $userCurrency\n", FILE_APPEND);
        
        $price_new = $AMOUNT / $userCurrencyRatio;
        file_put_contents($log_file, "  After user ratio conversion: $price_new\n", FILE_APPEND);
        
        $price_new = $price_new * $currencyratio;
        file_put_contents($log_file, "  After default ratio conversion: $price_new\n", FILE_APPEND);
        
        $AMOUNT = round($price_new, 2);
        $currency = $currencyCode;
        
        file_put_contents($log_file, "  Final Amount: $AMOUNT $currency\n", FILE_APPEND);
    } else {
        file_put_contents($log_file, "  No conversion needed for: $page_type\n", FILE_APPEND);
    }

    // ========================================================================
    // STEP 13: BUILD PAYMENT DATA
    // ========================================================================
    file_put_contents($log_file, "\n[STEP 13] Building payment data...\n", FILE_APPEND);
    
    $paymentData = [
        "amount" => $AMOUNT,
        "vCurrency" => $currency,
        "description" => $description,
        "iMemberId" => $GeneralMemberId,
        "UserType" => $dbUserType,
        "iOrderId" => $iOrderId,
        "iTripId" => $iTripId,
        "PAGE_TYPE" => $page_type,
        "customer_email" => $userData[0]['vEmail'] ?? '',
        "customer_name" => $userData[0]['vName'] ?? 'Customer',
    ];

    file_put_contents($log_file, "  Payment Data: " . json_encode($paymentData) . "\n", FILE_APPEND);

    // ========================================================================
    // STEP 14: PREPARE OUTPUT
    // ========================================================================
    file_put_contents($log_file, "\n[STEP 14] Preparing output...\n", FILE_APPEND);
    
    ob_end_clean();
    header('Content-Type: application/json');

    // ========================================================================
    // STEP 15: LOAD FLUTTERWAVE PAYMENT CLASS
    // ========================================================================
    file_put_contents($log_file, "\n[STEP 15] Loading FlutterwavePayment class...\n", FILE_APPEND);
    
    if (!class_exists('FlutterwavePayment')) {
        $fwp_file = __DIR__ . '/FlutterwavePayment.php';
        
        if (!file_exists($fwp_file)) {
            file_put_contents($log_file, "  ✗ ERROR: FlutterwavePayment.php not found at: $fwp_file\n", FILE_APPEND);
            throw new Exception("FlutterwavePayment.php not found at: $fwp_file");
        }
        
        require_once $fwp_file;
        file_put_contents($log_file, "  ✓ FlutterwavePayment class loaded\n", FILE_APPEND);
    } else {
        file_put_contents($log_file, "  ✓ FlutterwavePayment class already loaded\n", FILE_APPEND);
    }
    
    // ========================================================================
    // STEP 16: INSTANTIATE FLUTTERWAVE PAYMENT
    // ========================================================================
    file_put_contents($log_file, "\n[STEP 16] Instantiating FlutterwavePayment...\n", FILE_APPEND);
    
    $flutterwavePayment = new FlutterwavePayment();
    file_put_contents($log_file, "  ✓ FlutterwavePayment instantiated\n", FILE_APPEND);
    
    // ========================================================================
    // STEP 17: EXECUTE PAYMENT
    // ========================================================================
    file_put_contents($log_file, "\n[STEP 17] Executing payment...\n", FILE_APPEND);
    
    $result = $flutterwavePayment->execute($paymentData);
    file_put_contents($log_file, "  ✓ Payment execution completed\n", FILE_APPEND);
    file_put_contents($log_file, "  Result: " . json_encode($result) . "\n", FILE_APPEND);
    
    // ========================================================================
    // STEP 18: HANDLE RESULT
    // ========================================================================
    file_put_contents($log_file, "\n[STEP 18] Handling payment result...\n", FILE_APPEND);
    
    if ($result['Action'] == '1') {
        file_put_contents($log_file, "  ✓✓✓ PAYMENT SUCCESSFUL ✓✓✓\n", FILE_APPEND);
        echo json_encode($result);
        exit;
    } else {
        file_put_contents($log_file, "  ✗ PAYMENT FAILED: " . $result['message'] . "\n", FILE_APPEND);
        echo json_encode($result);
        exit;
    }

} catch (Exception $e) {
    file_put_contents($log_file, "\n[ERROR] Exception caught\n", FILE_APPEND);
    file_put_contents($log_file, "  Message: " . $e->getMessage() . "\n", FILE_APPEND);
    file_put_contents($log_file, "  File: " . $e->getFile() . "\n", FILE_APPEND);
    file_put_contents($log_file, "  Line: " . $e->getLine() . "\n", FILE_APPEND);
    file_put_contents($log_file, "  Stack trace:\n" . $e->getTraceAsString() . "\n", FILE_APPEND);
    
    ob_end_clean();
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode([
        'Action' => '0',
        'message' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine()
    ]);
    exit;
}
?>