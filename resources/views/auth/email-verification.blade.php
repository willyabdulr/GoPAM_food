<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · GoPAM food</title>
    <style>
        :root { color-scheme: light; font-family: Arial, sans-serif; background: #f7f5f1; color: #211b1d; }
        body { min-height: 100vh; margin: 0; display: grid; place-items: center; padding: 24px; box-sizing: border-box; }
        main { width: min(100%, 460px); padding: 36px; box-sizing: border-box; border-radius: 24px; background: #fff; text-align: center; box-shadow: 0 16px 48px #29131a12; }
        .mark { width: 58px; height: 58px; display: grid; place-items: center; margin: 0 auto 20px; border-radius: 18px; background: {{ $verified ? '#e8f5ef' : '#fbe8eb' }}; color: {{ $verified ? '#16845b' : '#8c2944' }}; font-size: 28px; }
        h1 { margin: 0 0 12px; font-size: 25px; }
        p { margin: 0; color: #77736f; line-height: 1.6; }
        .brand { margin-top: 28px; color: #77213e; font-size: 13px; font-weight: 700; }
    </style>
</head>
<body>
    <main>
        <div class="mark" aria-hidden="true">{{ $verified ? '✓' : '!' }}</div>
        <h1>{{ $title }}</h1>
        <p>{{ $message }}</p>
        <div class="brand">GoPAM food</div>
    </main>
</body>
</html>
