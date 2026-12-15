<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>@yield('title', 'Dolphins Hotel')</title>

    @include('partials.tailwind-brand')
    @stack('tailwind-config')

    <link rel="stylesheet" href="{{ asset('css/components/guest-navbar.css') }}">
    @stack('styles')
</head>

<body>
    @include('partials.guest-navbar')

    @yield('content')

    @include('partials.notification-modal')

    @stack('scripts')
</body>

</html>
