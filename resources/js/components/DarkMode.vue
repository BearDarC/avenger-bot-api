<template>
  <!-- 這裡只保留導覽列，不需要包覆整個頁面的 div -->
  <nav class="bg-white dark:bg-gray-800 shadow-md transition-colors duration-500 sticky top-0 z-50">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
      <div class="flex justify-between h-16 items-center">

        <!-- 左側：網站標題 -->
        <div class="flex-shrink-0 flex items-center">
          <span class="text-2xl font-bold text-gray-800 dark:text-white">
            🦸‍♂️ 復仇者聯盟
          </span>
        </div>

        <!-- 右側：切換按鈕 -->
        <div>
          <button @click="toggleDark"
                  class="flex items-center gap-2 px-4 py-2 rounded-lg bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 text-gray-800 dark:text-gray-200 transition-all focus:outline-none focus:ring-2 focus:ring-blue-500">
            <!-- 圖示變化 -->
            <span class="text-xl">{{ isDark ? '🌙' : '☀️' }}</span>
            <span class="hidden sm:inline font-medium">
              {{ isDark ? '深色模式' : '明亮模式' }}
            </span>
          </button>
        </div>

      </div>
    </div>
  </nav>
</template>

<script setup>
import {ref, onMounted} from 'vue';

const isDark = ref(false);

const toggleDark = () => {
  isDark.value = !isDark.value;
  updateTheme();
};

const updateTheme = () => {
  // 直接操作 html 標籤的 class
  const html = document.documentElement;

  if (isDark.value)
  {
    html.classList.add('dark');
    localStorage.setItem('theme', 'dark');
  }
  else
  {
    html.classList.remove('dark');
    localStorage.setItem('theme', 'light');
  }
};

// 初始化時檢查本地儲存
onMounted(() => {
  // 優先讀取 localStorage，如果沒有則讀取系統偏好
  if (localStorage.getItem('theme') === 'dark' ||
      (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches))
  {
    isDark.value = true;
    document.documentElement.classList.add('dark');
  }
  else
  {
    isDark.value = false;
    document.documentElement.classList.remove('dark');
  }
});
</script>