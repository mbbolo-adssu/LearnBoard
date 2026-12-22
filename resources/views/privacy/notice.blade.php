@use('App\Support\Ui')
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Privacy notice · LearnBoard</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Space+Grotesk:wght@500;700&display=swap">
    <meta name="theme-color" content="#063D14">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="apple-touch-icon" href="{{ asset('img/icons/apple-touch-icon.png') }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="LearnBoard">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=43">
</head>
<body>
<header class="row between" style="max-width:960px;margin:0 auto;padding:1.2rem 1.5rem">
    @include('partials.brand', ['size' => 46, 'class' => 'start'])
    @auth<a class="btn btn-secondary" href="{{ route('privacy.center') }}">Privacy center</a>@else<a class="btn btn-secondary" href="{{ route('login') }}">Sign in</a>@endauth
</header>
<main id="main" style="max-width:960px;margin:0 auto;padding:0 1.5rem 3rem">
    <h1>Privacy notice</h1>
    <div class="card">@include('privacy._notice')</div>
</main>
<footer class="site-foot">{{ \App\Support\Ui::copyright() }} · {{ \App\Support\Ui::schoolName() }}</footer>
</body>
</html>
