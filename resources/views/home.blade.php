<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Avenger</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<!-- 這裡加個預設背景色，讓整體看起來更協調 -->
<body class="bg-gray-100 dark:bg-gray-900 transition-colors duration-500">
<div id="app">
    <!-- 上方導覽列與切換按鈕 (保留原本的功能) -->
    <dark-mode></dark-mode>

    <!-- 下方主要內容區：英雄管理系統 -->
    <main class="container mx-auto py-8">
        <hero-manager></hero-manager>
    </main>
</div>
</body>
</html>