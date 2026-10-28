<!doctype html>
<html lang="{{ $locale }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;padding:32px 18px;background:#f0f3f7;color:#20252e;font-family:Arial,sans-serif;line-height:1.6">
<div style="max-width:560px;margin:auto;background:#ffffff;border:1px solid #d8dee8;border-radius:10px;padding:30px">
<p style="color:#566378;font-size:13px;margin-top:0">{{ $site }}</p>
<h1 style="font-size:24px;line-height:1.3">{{ $copy['subject'] }}</h1>
<p>{{ $copy['greeting'] }} {{ $name }},</p><p>{{ $copy['intro'] }}</p>
<p style="margin:28px 0"><a href="{{ $url }}" style="display:inline-block;background:#294f89;color:#ffffff;text-decoration:none;border-radius:5px;padding:12px 20px">{{ $copy['action'] }}</a></p>
<p>{{ $copy['expiry'] }}</p><p>{{ $copy['ignore'] }}</p>
<p style="font-size:12px;color:#566378;margin-top:28px">{{ $copy['fallback'] }}<br><a href="{{ $url }}" style="color:#294f89;word-break:break-all">{{ $url }}</a></p>
</div></body></html>
