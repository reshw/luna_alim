<?php
// CORS 헤더 설정
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json; charset=utf-8');

// OPTIONS 요청 처리
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// POST만 허용
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// ============================================
// 로그 함수
// ============================================
function writeLog($message, $data = null) {
    $logFile = __DIR__ . '/alimtalk_debug.log';
    $timestamp = date('Y-m-d H:i:s');
    $logMessage = "[{$timestamp}] {$message}";
    
    if ($data !== null) {
        $logMessage .= "\n" . print_r($data, true);
    }
    
    $logMessage .= "\n" . str_repeat('-', 80) . "\n";
    
    file_put_contents($logFile, $logMessage, FILE_APPEND);
}

// 시작 로그
writeLog('=== 알림톡 API 호출 시작 ===');
writeLog('요청 메소드', $_SERVER['REQUEST_METHOD']);
writeLog('요청 IP', $_SERVER['REMOTE_ADDR'] ?? 'unknown');

// 설정 파일 로드
require_once __DIR__ . '/config.php';
writeLog('config.php 로드 완료');

try {
    // JSON 데이터 파싱
    $json = file_get_contents('php://input');
    writeLog('받은 JSON 원본', $json);
    
    $data = json_decode($json, true);
    
    if (!$data) {
        writeLog('❌ JSON 파싱 실패');
        throw new Exception('Invalid JSON data');
    }
    
    writeLog('✅ JSON 파싱 성공', $data);
    
    // 필수 필드 검증
    $required = ['name', 'phone', 'checkIn', 'checkOut'];
    foreach ($required as $field) {
        if (empty($data[$field])) {
            writeLog("❌ 필수 필드 누락: {$field}");
            throw new Exception("Missing required field: {$field}");
        }
    }
    writeLog('✅ 필수 필드 검증 통과');
    
    // 날짜 계산
    $checkinDate = new DateTime($data['checkIn']);
    $checkoutDate = new DateTime($data['checkOut']);
    $interval = $checkinDate->diff($checkoutDate);
    $nights = $interval->days;
    $days = $nights + 1;
    $cost = $nights * 30000;
    
    writeLog('날짜 계산 결과', [
        'checkIn' => $checkinDate->format('Y-m-d'),
        'checkOut' => $checkoutDate->format('Y-m-d'),
        'nights' => $nights,
        'days' => $days,
        'cost' => $cost
    ]);
    
    // 전화번호 정제
    $phone = preg_replace('/[^0-9]/', '', $data['phone']);
    if (strlen($phone) < 10) {
        writeLog('❌ 전화번호 형식 오류', $phone);
        throw new Exception('Invalid phone number format');
    }
    writeLog('✅ 전화번호 정제 완료', $phone);
    
    // 현관 비밀번호 (전화번호 뒤 4자리)
    $password = substr($phone, -4);
    writeLog('현관 비밀번호 생성', $password . '11*');
    
    // 계좌 정보
    $accountInfo = ALIGO_ACCOUNT;
    
    // === 알림톡 발송 (enabled가 true일 때만) ===
    $alimtalkResult = ['success' => null, 'message' => '알림톡 기능이 비활성화되어 있습니다.'];
    
    if (!empty($data['alimtalkEnabled']) && $data['alimtalkEnabled'] === true) {
        writeLog('📱 알림톡 발송 시작 (enabled=true)');
        $alimtalkResult = sendAlimtalk($data, $phone, $nights, $days, $cost, $password, $accountInfo);
    } else {
        writeLog('⏭️ 알림톡 발송 건너뜀 (enabled=false 또는 미설정)', [
            'alimtalkEnabled' => $data['alimtalkEnabled'] ?? 'not set'
        ]);
    }
    
    writeLog('최종 응답 데이터', [
        'success' => true,
        'alimtalk' => $alimtalkResult
    ]);
    
    // 응답 반환
    echo json_encode([
        'success' => true,
        'alimtalk' => $alimtalkResult
    ], JSON_UNESCAPED_UNICODE);
    
    writeLog('=== 알림톡 API 처리 완료 ===');
    
} catch (Exception $e) {
    writeLog('❌❌❌ 에러 발생 ❌❌❌', [
        'message' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'trace' => $e->getTraceAsString()
    ]);
    
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}

// ============================================
// 알림톡 발송 함수 (알리고 API)
// ============================================
function sendAlimtalk($data, $phone, $nights, $days, $cost, $password, $accountInfo) {
    try {
        writeLog('📝 알림톡 메시지 생성 시작');
        
        // 알림톡 메시지 생성
        $message = $data['name'] . "님(꺄아)\n";
        $message .= "조강 308 게스트 예약되었습니다.\n\n";
        $message .= "[예약안내]\n";
        $message .= "· 입실일 : " . $data['checkIn'] . "\n";
        $message .= "· 퇴실일 : " . $data['checkOut'] . "\n";
        $message .= "   - {$nights}박 {$days}일\n\n";
        $message .= "[이용료]\n";
        $message .= "· 게스트 비용 : " . number_format($cost) . "원(3만원/1박)\n";
        $message .= "· {$accountInfo}\n\n";
        $message .= "[현관 번호] : {$password}11*\n";
        $message .= "(입실일~퇴실일에만 사용 가능합니다)";
        
        if (!empty($data['memo'])) {
            $message .= "\n\n[메모]\n" . $data['memo'];
        }
        
        writeLog('생성된 메시지', $message);
        
        // 알리고 API 호출
        $postData = [
            'apikey' => ALIGO_API_KEY,
            'userid' => ALIGO_USER_ID,
            'senderkey' => ALIGO_SENDER_KEY,
            'tpl_code' => 'TW_5514',
            'sender' => ALIGO_SENDER,
            'receiver_1' => $phone,
            'subject_1' => 'JH308',
            'message_1' => $message,
            'emtitle_1' => '게스트 예약안내',
            'button_1' => json_encode([
                'button' => [[
                    'name' => '게스트 현황 보기',
                    'linkType' => 'WL',
                    'linkM' => 'https://www.lunagarden.co.kr/guest'
                ]]
            ])
        ];
        
        writeLog('알리고 API 요청 데이터', [
            'apikey' => substr(ALIGO_API_KEY, 0, 10) . '...',  // 보안상 일부만
            'userid' => ALIGO_USER_ID,
            'senderkey' => substr(ALIGO_SENDER_KEY, 0, 10) . '...',
            'tpl_code' => 'TW_5514',
            'sender' => ALIGO_SENDER,
            'receiver_1' => $phone,
            'subject_1' => 'JH308',
            'message_length' => strlen($message)
        ]);
        
        writeLog('🌐 알리고 API 호출 시작');
        
        $ch = curl_init('https://kakaoapi.aligo.in/akv10/alimtalk/send/');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($postData),
            CURLOPT_TIMEOUT => 30
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        
        writeLog('알리고 API 응답', [
            'http_code' => $httpCode,
            'curl_error' => $curlError ?: 'none',
            'response' => $response
        ]);
        
        if ($httpCode !== 200) {
            writeLog('❌ 알리고 API HTTP 에러', $httpCode);
            throw new Exception('Alimtalk API returned status: ' . $httpCode);
        }
        
        $result = json_decode($response, true);
        
        if (!$result) {
            writeLog('❌ 알리고 응답 JSON 파싱 실패', $response);
            throw new Exception('Failed to parse Alimtalk API response');
        }
        
        writeLog('알리고 API 결과 코드', [
            'code' => $result['code'],
            'message' => $result['message'] ?? 'no message',
            'full_result' => $result
        ]);
        
        $finalResult = [
            'success' => $result['code'] === 0,
            'message' => $result['code'] === 0 ? '알림톡이 발송되었습니다.' : '알림톡 발송에 실패했습니다.',
            'detail' => $result
        ];
        
        if ($result['code'] === 0) {
            writeLog('✅ 알림톡 발송 성공!');
        } else {
            writeLog('❌ 알림톡 발송 실패', $result);
        }
        
        return $finalResult;
        
    } catch (Exception $e) {
        writeLog('❌ sendAlimtalk 함수 에러', [
            'message' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ]);
        
        return [
            'success' => false,
            'message' => '알림톡 발송 중 오류가 발생했습니다.',
            'error' => $e->getMessage()
        ];
    }
}