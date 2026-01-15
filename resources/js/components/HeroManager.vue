<template>
  <div class="p-6 max-w-7xl mx-auto">
    <!-- 標題區：包含標題與管理按鈕 -->
    <div class="flex justify-between items-center mb-8 h-16">
      <h2 class="text-3xl font-bold text-gray-800 dark:text-white border-l-4 border-blue-500 pl-4">
        英雄列表
      </h2>

      <!-- 右上角功能按鈕區 -->
      <div class="flex gap-3 items-center">
        <!-- 新增按鈕 (使用 v-show 或 opacity/transition 讓它滑入，而不是硬生生插入) -->
        <!-- 這裡改用 transition 搭配 v-if，讓它出現得更自然且不推擠版面 -->
        <transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0 translate-x-2"
            enter-to-class="opacity-100 translate-x-0"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100 translate-x-0"
            leave-to-class="opacity-0 translate-x-2"
        >
          <button v-if="isManageMode"
                  @click="addHero"
                  class="bg-green-600 hover:bg-green-700 text-white font-bold py-2 px-6 rounded-lg shadow-md flex items-center gap-2 whitespace-nowrap">
            <span class="text-xl leading-none">+</span> 新增
          </button>
        </transition>

        <!-- 管理模式切換按鈕 -->
        <!-- 注意：這裡沒有 v-if，它永遠存在 -->
        <button @click="toggleManageMode"
                :class="isManageMode ? 'bg-red-500 hover:bg-red-600' : 'bg-gray-600 hover:bg-gray-700'"
                class="text-white font-bold py-2 px-6 rounded-lg shadow-md transition-colors flex items-center gap-2 whitespace-nowrap min-w-[140px] justify-center">
          <span>{{ isManageMode ? '🔓 結束管理' : '🔒 開啟管理' }}</span>
        </button>
      </div>
    </div>

    <!-- 載入中提示 -->
    <div v-if="loading" class="text-center text-gray-500 text-xl py-10">
      資料載入中...
    </div>

    <!-- 列表顯示區 -->
    <div v-else class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-6">

      <!-- 英雄卡片 -->
      <div v-for="hero in heroes" :key="hero.id"
           class="bg-white dark:bg-gray-800 rounded-lg shadow-lg border border-gray-200 dark:border-gray-700 relative group h-64 flex flex-col overflow-hidden transition-all hover:shadow-xl">

        <!-- [管理模式專屬] 編輯與刪除按鈕 (右上角方塊) -->
        <div v-if="isManageMode" class="absolute top-0 right-0 z-20 flex">
          <!-- 編輯按鈕 (藍色方塊) -->
          <button @click.stop="editHero(hero)"
                  class="bg-blue-600 hover:bg-blue-700 text-white w-10 h-10 flex items-center justify-center shadow-md transition-colors border-l border-b border-white/20"
                  title="編輯">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24"
                 stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
            </svg>
          </button>

          <!-- 刪除按鈕 (紅色方塊，圓角右上) -->
          <button @click.stop="deleteHero(hero)"
                  class="bg-red-600 hover:bg-red-700 text-white w-10 h-10 flex items-center justify-center shadow-md transition-colors rounded-tr-lg border-b border-white/20"
                  title="刪除">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24"
                 stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
            </svg>
          </button>
        </div>

        <!-- 圖片區 -->
        <div class="flex-grow bg-gray-200 dark:bg-gray-700 flex items-center justify-center overflow-hidden relative">
            <span class="text-6xl text-gray-400 dark:text-gray-500 select-none font-bold opacity-30">
                {{ hero.name ? hero.name.charAt(0).toUpperCase() : '?' }}
            </span>
        </div>

        <!-- 文字區 -->
        <div class="p-4 bg-white dark:bg-gray-800 z-10 relative">
          <h3 class="text-lg font-bold text-gray-800 dark:text-white truncate">
            {{ hero.name }}
          </h3>
          <p class="text-xs text-gray-500 dark:text-gray-400 font-mono mt-1">
            ID: {{ hero.id }}
          </p>
        </div>

      </div>
    </div>
  </div>
</template>

<script setup>
import {ref, onMounted} from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2'; // 1. 引入 SweetAlert2

const heroes = ref([]);
const loading = ref(true);
const isManageMode = ref(false);

const fetchHeroes = async () => {
  try
  {
    loading.value = true;
    const response = await axios.get('/api/heroes');
    heroes.value = response.data;
  }
  catch (err)
  {
    console.error('發生錯誤:', err);
    // 錯誤提示也改用 Swal
    Swal.fire({
      icon: 'error',
      title: '讀取失敗',
      text: '無法取得英雄資料，請稍後再試。',
    });
  }
  finally
  {
    loading.value = false;
  }
};

const toggleManageMode = () => {
  isManageMode.value = !isManageMode.value;

  // 可以選擇性加上切換提示 (看你想不想加)
  if (isManageMode.value)
  {
    const Toast = Swal.mixin({
      toast: true,
      position: 'top-end',
      showConfirmButton: false,
      timer: 3000,
      timerProgressBar: true,
      didOpen: (toast) => {
        toast.addEventListener('mouseenter', Swal.stopTimer)
        toast.addEventListener('mouseleave', Swal.resumeTimer)
      }
    })

    Toast.fire({
      icon: 'warning',
      title: '已進入管理模式'
    })
  }
};

const addHero = async () => {
  const result = await Swal.fire({
    title: '新增英雄',
    input: 'text',
    inputLabel: '請輸入英雄名稱',
    inputPlaceholder: '例如：鋼鐵人',
    showCancelButton: true,
    confirmButtonText: '新增',
    cancelButtonText: '取消',
    confirmButtonColor: '#10B981',
    inputValidator: (value) => {
      if (!value)
      {
        return '名稱不能為空！'
      }
    }
  });

  if (!result.isConfirmed)
  {
    return;
  }

  const newName = result.value;

  try
  {
    Swal.fire({
      title: '新增中...',
      allowOutsideClick: false,
      didOpen: () => {
        Swal.showLoading();
      }
    });

    await axios.post('/api/heroes', {
      name: newName
    });

    Swal.fire({
      icon: 'success',
      title: '新增成功',
      text: `已新增英雄：${newName}`,
      timer: 1500,
      showConfirmButton: false
    });

    fetchHeroes();

  }
  catch (error)
  {
    console.error(error);
    Swal.fire({
      icon: 'error',
      title: '新增失敗',
      text: '可能是名稱太長或網路問題。'
    });
  }
};

const editHero = async (hero) => {
  const result = await Swal.fire({
    title: '編輯英雄名稱',
    input: 'text',
    inputLabel: '請輸入新的名稱',
    inputValue: hero.name,
    showCancelButton: true,
    confirmButtonText: '儲存',
    cancelButtonText: '取消',
    inputValidator: (value) => {
      if (!value)
      {
        return '名稱不能為空！'
      }
    }
  });

  if (!result.isConfirmed)
  {
    return;
  }

  const newName = result.value;

  if (newName && newName === hero.name)
  {
    Swal.fire({
      icon: 'warning',
      title: '沒有變更',
      text: '修改英雄名字不得相同，或者您沒有做任何修改。'
    });
    return;
  }

  try
  {
    // 顯示讀取中
    Swal.fire({
      title: '更新中...',
      allowOutsideClick: false,
      didOpen: () => {
        Swal.showLoading();
      }
    });

    await axios.put(`/api/heroes/${hero.id}`, {
      name: newName
    });

    Swal.fire({
      icon: 'success',
      title: '更新成功',
      text: `英雄名稱已更改為：${newName}`,
      timer: 1500,
      showConfirmButton: false
    });

    fetchHeroes();

  }
  catch (error)
  {
    Swal.fire({
      icon: 'error',
      title: '更新失敗',
      text: '請檢查網路連線或稍後再試。'
    });
  }
};


const deleteHero = (hero) => {
  Swal.fire({
    title: `確定要刪除 【 ${hero.name} 】嗎？`,
    text: "刪除後將無法復原！",
    icon: 'warning',
    showCancelButton: true,
    confirmButtonColor: '#d33',
    cancelButtonColor: '#3085d6',
    confirmButtonText: '是的，刪除它！',
    cancelButtonText: '取消'
  }).then(async (result) => {
    if (result.isConfirmed)
    {
      try
      {
        await axios.delete(`/api/heroes/${hero.id}`);

        Swal.fire(
            '已刪除！',
            `英雄 ID ${hero.id} 已被移除。`,
            'success'
        );

        fetchHeroes();

      }
      catch (error)
      {
        console.error(error);
        Swal.fire(
            '刪除失敗',
            '請稍後再試',
            'error'
        );
      }
    }
  });
};

onMounted(() => {
  fetchHeroes();
});
</script>