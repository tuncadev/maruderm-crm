<!doctype html>
<html lang="{{ $locale }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body class="m-0 bg-slate-50 p-6 font-sans leading-relaxed text-slate-900">
<div class="mx-auto max-w-xl rounded-lg border border-slate-300 bg-white p-6">
<p class="mt-0 text-sm text-slate-600">{{ $site }}</p>
<h1 class="text-2xl font-semibold leading-tight">{{ $copy['subject'] }}</h1>
<p>{{ $copy['greeting'] }} {{ $name }},</p><p>{{ $copy['intro'] }}</p>
<p class="my-6"><a href="{{ $url }}" class="inline-block rounded-md bg-blue-600 px-4 py-3 text-white no-underline">{{ $copy['action'] }}</a></p>
<p>{{ $copy['expiry'] }}</p><p>{{ $copy['ignore'] }}</p>
<p class="mt-6 text-xs text-slate-600">{{ $copy['fallback'] }}<br><a href="{{ $url }}" class="break-all text-blue-700">{{ $url }}</a></p>
</div></body></html>
