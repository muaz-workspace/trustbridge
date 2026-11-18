<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · TrustBridge</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #f4f6fb; color: #1b2433; margin: 0;
               display: flex; min-height: 100vh; align-items: center; justify-content: center; padding: 16px; }
        .card { background: #fff; border-radius: 16px; padding: 32px 24px; max-width: 420px; width: 100%;
                text-align: center; box-shadow: 0 4px 24px rgba(0,0,0,.06); }
        h1 { font-size: 1.4rem; margin: 0 0 12px; }
        p { color: #4a5568; line-height: 1.5; }
        .code { font-family: ui-monospace, Menlo, monospace; font-size: 2.2rem; font-weight: 700;
                letter-spacing: .35em; padding: 12px 0 12px .35em; background: #eef2ff; border-radius: 12px; margin: 8px 0; }
        .hint { font-size: .9rem; margin-top: 20px; }
        a.button { display: inline-block; margin-top: 16px; background: #2563eb; color: #fff;
                   padding: 12px 24px; border-radius: 10px; text-decoration: none; font-weight: 600; }
    </style>
</head>
<body>
    <div class="card">
        <h1>{{ $title }}</h1>
        <p>{{ $message }}</p>
        @isset($code)<div class="code">{{ $code }}</div>@endisset
        <a class="button" href="{{ $appLink }}">{{ $buttonText ?? 'Back to TrustBridge' }}</a>
        @isset($hint)<p class="hint">{{ $hint }}</p>@endisset
    </div>
</body>
</html>
