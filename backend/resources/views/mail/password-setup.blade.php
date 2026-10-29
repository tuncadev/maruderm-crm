<!doctype html>
<html lang="{{ $locale }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body class="m-[0px] py-[32px] px-[18px] bg-[#f0f3f7] text-[#20252e] [font-family:Arial,sans-serif] leading-[1.6]">
<div class="max-w-[560px] m-auto bg-[#ffffff] [border:1px_solid_#d8dee8] rounded-[10px] p-[30px]">
<p class="text-[#566378] text-[13px] mt-[0px]">{{ $site }}</p>
<h1 class="text-[24px] leading-[1.3]">{{ $copy['subject'] }}</h1>
<p>{{ $copy['greeting'] }} {{ $name }},</p><p>{{ $copy['intro'] }}</p>
<p class="my-[28px] mx-[0px]"><a href="{{ $url }}" class="inline-block bg-[#294f89] text-[#ffffff] no-underline rounded-[5px] py-[12px] px-[20px]">{{ $copy['action'] }}</a></p>
<p>{{ $copy['expiry'] }}</p><p>{{ $copy['ignore'] }}</p>
<p class="text-[12px] text-[#566378] mt-[28px]">{{ $copy['fallback'] }}<br><a href="{{ $url }}" class="text-[#294f89] break-all">{{ $url }}</a></p>
</div></body></html>
