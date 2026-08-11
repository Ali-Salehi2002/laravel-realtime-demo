<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    @php
        $shareTitle = 'اعماق | بازی آنلاین Abyss';
        $shareDescription = 'اعماق، نسخه آنلاین چندنفره بازی رومیزی Abyss؛ اتاق بسازید، دوستانتان را دعوت کنید و برای فرمانروایی بر اعماق رقابت کنید.';
        $shareImage = asset('images/social-preview.png');
        $shareUrl = url()->current();
    @endphp
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="{{ $shareDescription }}">
    <meta name="theme-color" content="#031019">

    <meta property="og:locale" content="fa_IR">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="اعماق">
    <meta property="og:title" content="{{ $shareTitle }}">
    <meta property="og:description" content="{{ $shareDescription }}">
    <meta property="og:url" content="{{ $shareUrl }}">
    <meta property="og:image" content="{{ $shareImage }}">
    <meta property="og:image:type" content="image/png">
    <meta property="og:image:width" content="1731">
    <meta property="og:image:height" content="909">
    <meta property="og:image:alt" content="نشان بازی اعماق در ژرفای اقیانوس">

    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $shareTitle }}">
    <meta name="twitter:description" content="{{ $shareDescription }}">
    <meta name="twitter:image" content="{{ $shareImage }}">
    <meta name="twitter:image:alt" content="نشان بازی اعماق در ژرفای اقیانوس">

    <link rel="canonical" href="{{ $shareUrl }}">
    <link rel="icon" type="image/png" sizes="any" href="{{ asset('images/logo.png') }}?v=1">
    <title>{{ $shareTitle }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @inertiaHead
</head>
<body>
    @inertia
</body>
</html>
