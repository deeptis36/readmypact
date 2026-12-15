<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'ReadMyPact Admin')</title>
    <link rel="icon" href="/favicon.svg">
    @vite(['resources/css/app.css', $entry])
</head>
<body class="min-h-screen bg-slate-50 text-[#091c33]">
    @yield('content')
    <noscript>Enable JavaScript to use ReadMyPact Admin.</noscript>
</body>
</html>
