<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="api-base-url" content="{{ url('/') }}">
    <meta name="app-env" content="{{ config('app.env') }}">
    <title>Avenger</title>
    <!-- 先只載入 CSS -->
    @vite('resources/css/app.css')
</head>

<body class="bg-gray-100 dark:bg-gray-900 transition-colors duration-500">
<div id="app">

    <dark-mode></dark-mode>

    <main class="container mx-auto py-8">
        <hero-manager></hero-manager>
    </main>
</div>
@vite('resources/js/app.js')
</body>
</html>