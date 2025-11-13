# 카페24 PHP 알림톡 API 배포 가이드

## 📁 파일 업로드

FTP로 다음 파일들을 업로드하세요:

```
[카페24 FTP 루트]/
└── guest/
    ├── send_alimtalk.php    ← 메인 API 파일
    ├── config.php           ← 환경변수 (⚠️ 반드시 수정 필요)
    └── .htaccess            ← 보안 설정
```

## 🔧 설정 순서

### 1. FTP 접속
- 호스트: 112.175.247.177
- FTP 클라이언트로 접속 (FileZilla 등)

### 2. config.php 수정
```php
define('RESEND_API_KEY', 'your_resend_api_key_here');
define('ALIGO_API_KEY', 'your_aligo_api_key');
define('ALIGO_USER_ID', 'your_aligo_user_id');
define('ALIGO_SENDER_KEY', 'your_aligo_sender_key');
define('ALIGO_SENDER', '01012345678');  // 발신번호
```

### 3. 알리고 IP 등록
1. 알리고 관리자 페이지 로그인
2. IP 화이트리스트에 **112.175.247.177** 등록

### 4. 카페24 PHP 버전 확인
- 카페24 관리자 → 호스팅 관리 → PHP 설정
- **PHP 7.4 이상** 권장

## 🧪 테스트

### API 엔드포인트
```
https://yourdomain.com/guest/send_alimtalk.php
```

### 테스트 cURL (터미널)
```bash
curl -X POST https://yourdomain.com/guest/send_alimtalk.php \
  -H "Content-Type: application/json" \
  -d '{
    "name": "홍길동",
    "phone": "01012345678",
    "checkIn": "2024-01-01",
    "checkOut": "2024-01-03",
    "alimtalkEnabled": false
  }'
```

### React 앱에서 호출 (기존 Netlify 부분 교체)
```javascript
// 기존 코드에서 엔드포인트만 변경
const response = await fetch(
  'https://yourdomain.com/guest/send_alimtalk.php',
  {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(reservationData)
  }
);
```

## 📋 체크리스트

- [ ] FTP로 3개 파일 업로드
- [ ] config.php에 실제 API 키 입력
- [ ] 알리고에 112.175.247.177 IP 등록
- [ ] 카페24 PHP 7.4+ 설정 확인
- [ ] 테스트 요청 보내서 응답 확인
- [ ] React 앱의 엔드포인트 URL 변경
- [ ] 실제 예약으로 이메일/알림톡 발송 테스트

## 🔍 문제 해결

### config.php 직접 접근 가능?
→ .htaccess가 제대로 업로드됐는지 확인
→ https://yourdomain.com/guest/config.php 접속 시 403 에러 나와야 정상

### 알림톡 발송 실패?
→ 알리고 IP 등록 확인
→ config.php의 ALIGO_* 값들 확인
→ send_alimtalk.php 응답의 `alimtalk.detail` 확인

### CORS 에러?
→ send_alimtalk.php 상단의 CORS 헤더 확인
→ 필요시 특정 도메인만 허용하도록 수정:
```php
header('Access-Control-Allow-Origin: https://www.lunagarden.co.kr');
```

## 🚀 완료 후

Netlify Functions의 send-notification.js는:
- 삭제하거나
- 백업 용도로 보관

React 앱에서는 새로운 카페24 엔드포인트만 사용!