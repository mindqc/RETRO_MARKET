<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }} - izithrift</title>
    <style>
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #F4EBDD;
            color: #302D2A;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            padding: 20px;
            box-sizing: border-box;
        }
        .card {
            width: 100%;
            max-width: 440px;
            background: #FFFFFF;
            border: 1px solid #E9DDCB;
            border-radius: 18px;
            padding: 32px 24px;
            text-align: center;
            box-shadow: 0 12px 30px rgba(41, 70, 56, 0.08);
        }
        .badge {
            width: 64px;
            height: 64px;
            border-radius: 999px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 30px;
            font-weight: 700;
            margin-bottom: 16px;
        }
        .badge-success {
            background: #E6F4EA;
            color: #294638;
        }
        .badge-error {
            background: #FCE8E6;
            color: #873A43;
        }
        h1 {
            margin: 0 0 10px;
            font-size: 22px;
            color: #294638;
        }
        p {
            margin: 0 0 18px;
            font-size: 15px;
            line-height: 1.55;
            color: #5C554E;
        }
        .meta {
            background: #F9F4EC;
            border: 1px solid #E9DDCB;
            border-radius: 12px;
            padding: 12px 14px;
            font-size: 14px;
            color: #302D2A;
        }
        .meta div + div {
            margin-top: 6px;
        }
    </style>
</head>
<body>
    <main class="card">
        <div class="badge {{ $success ? 'badge-success' : 'badge-error' }}">
            {{ $success ? '✓' : '!' }}
        </div>
        <h1>{{ $title }}</h1>
        <p>{{ $message }}</p>
        @if (!empty($order_code) || $amount !== null)
            <div class="meta">
                @if (!empty($order_code))
                    <div><strong>Mã đơn hàng:</strong> {{ $order_code }}</div>
                @endif
                @if ($amount !== null)
                    <div><strong>Số tiền:</strong> {{ number_format((float) $amount, 0, ',', '.') }} đ</div>
                @endif
            </div>
        @endif
    </main>
</body>
</html>
