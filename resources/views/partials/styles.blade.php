<link rel="stylesheet" href="{{ asset('css/pages/home.css') }}">

<style>
    :root {
        --hero-image: url('{{ $hotelSetting?->hero_image ? asset('storage/'.$hotelSetting->hero_image) : asset('images/hero.jpg') }}');
    }
</style>
