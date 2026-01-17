`
<template>
  <div class="p-6 max-w-7xl mx-auto">
    <div class="flex justify-between items-center mb-8 h-16">
      <h2 class="text-3xl font-bold text-gray-800 dark:text-white border-l-4 border-blue-500 pl-4">
        英雄列表
      </h2>

      <div class="flex gap-3 items-center">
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

        <button @click="toggleManageMode"
                :class="isManageMode ? 'bg-red-500 hover:bg-red-600' : 'bg-gray-600 hover:bg-gray-700'"
                class="text-white font-bold py-2 px-6 rounded-lg shadow-md transition-colors flex items-center gap-2 whitespace-nowrap min-w-[140px] justify-center">
          <span>{{ isManageMode ? '🔓 結束管理' : '🔒 開啟管理' }}</span>
        </button>
      </div>
    </div>

    <div v-if="loading" class="flex flex-col items-center justify-center py-20">
      <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-blue-500 mb-4"></div>
      <p class="text-gray-500 text-xl">資料載入中...</p>
    </div>

    <div v-else class="relative min-h-[400px]">

      <transition
          enter-active-class="transition opacity-0 duration-200"
          enter-to-class="opacity-100"
          leave-active-class="transition opacity-100 duration-200"
          leave-to-class="opacity-0"
      >
        <div v-if="isUpdating"
             class="absolute inset-0 z-30 bg-white/60 dark:bg-gray-900/60 flex items-center justify-center backdrop-blur-[2px] rounded-xl">
          <div
              class="flex flex-col items-center bg-white dark:bg-gray-800 p-6 rounded-2xl shadow-2xl border border-gray-100 dark:border-gray-700">
            <div class="animate-spin rounded-full h-10 w-10 border-4 border-blue-500 border-t-transparent mb-3"></div>
            <p class="text-blue-600 dark:text-blue-400 font-medium">更新資料中...</p>
          </div>
        </div>
      </transition>

      <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-6">
        <div v-for="hero in heroes" :key="hero.id"
             class="bg-white dark:bg-gray-800 rounded-lg shadow-lg border border-gray-200 dark:border-gray-700 relative group h-64 flex flex-col overflow-hidden transition-all hover:shadow-xl">

          <div v-if="isManageMode" class="absolute top-0 right-0 z-20 flex">
            <button @click.stop="triggerUpload(hero.id)"
                    class="bg-amber-500 hover:bg-amber-600 text-white w-10 h-10 flex items-center justify-center shadow-md transition-colors border-l border-b border-white/20"
                    title="上傳圖片">
              <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24"
                   stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/>
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/>
              </svg>
            </button>

            <button @click.stop="editHero(hero)"
                    class="bg-blue-600 hover:bg-blue-700 text-white w-10 h-10 flex items-center justify-center shadow-md transition-colors border-l border-b border-white/20"
                    title="編輯">
              <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24"
                   stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
              </svg>
            </button>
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

          <div class="flex-grow bg-gray-200 dark:bg-gray-700 flex items-center justify-center overflow-hidden relative">
            <img v-if="hero.md5 && !hero.imageError"
                 :src="`/UploadPhoto/${hero.md5}`"
                 @error="hero.imageError = true"
                 class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-110"/>
            <span class="text-6xl text-gray-400 dark:text-gray-500 select-none font-bold opacity-30">
                {{ hero.name ? hero.name.charAt(0).toUpperCase() : '?' }}
            </span>
          </div>

          <div class="p-4 bg-white dark:bg-gray-800 z-10 relative">
            <h3 class="text-lg font-bold text-gray-800 dark:text-white truncate">{{ hero.name }}</h3>
            <p class="text-xs text-gray-500 dark:text-gray-400 font-mono mt-1">ID: {{ hero.id }}</p>
          </div>
        </div>
      </div>
    </div>
    <input type="file" ref="fileInput" class="hidden" accept="image/*" @change="handleFileUpload"/>
  </div>
</template>

<script setup>
import {ref, onMounted} from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

const heroes = ref([]);
const loading = ref(true);
const isUpdating = ref(false);
const isManageMode = ref(false);
const adminToken = ref(localStorage.getItem('adminToken') || '');

const fileInput = ref(null);
const currentUploadId = ref(null);


// 修改：接受 showOverlay 參數
const fetchHeroes = async (showOverlay = false) => {
  try
  {
    if (heroes.value.length === 0) loading.value = true;
    if (showOverlay) isUpdating.value = true;

    const response = await axios.get('/api/heroes');
    heroes.value = response.data;
  }
  catch (err)
  {
    console.error('發生錯誤:', err);
    Swal.fire({
      icon: 'error',
      title: '讀取失敗',
      text: '無法取得英雄資料'
    });
  }
  finally
  {
    loading.value = false;
    isUpdating.value = false;
  }
};

// 觸發檔案上傳視窗
const triggerUpload = (heroId) => {
  currentUploadId.value = heroId;
  fileInput.value.click();
};

const handleFileUpload = async (event) => {
  const file = event.target.files[0];
  if (!file) return;

  const formData = new FormData();
  formData.append('image', file);

  try
  {
    Swal.fire({
      title: '上傳中...',
      allowOutsideClick:
          false, didOpen: () => Swal.showLoading()
    });

    await axios.post(`/api/heroes/uploadImage/${currentUploadId.value}`, formData, {
      headers: {
        'Content-Type': 'multipart/form-data',
        'X-Admin-Token': adminToken.value
      }
    });

    Swal.fire({
      icon: 'success',
      title: '上傳成功',
      timer: 1000,
      showConfirmButton: false
    });
    event.target.value = '';

    fetchHeroes(true);
  }
  catch (error)
  {
    Swal.fire('上傳失敗', '檔案可能太大或權限不足', 'error');
  }
};

const toggleManageMode = async () => {
  if (isManageMode.value)
  {
    isManageMode.value = false;
    adminToken.value = '';
    localStorage.removeItem('adminToken');
    Swal.fire({
      icon: 'info',
      title: '已結束管理模式',
      timer: 1000,
      showConfirmButton: false
    });
    return;
  }

  const {value: password} = await Swal.fire({
    title: '請輸入管理員密碼',
    input: 'password',
    showCancelButton: true,
    confirmButtonText: '驗證',
  });

  if (password)
  {
    try
    {
      Swal.fire({title: '驗證中...', didOpen: () => Swal.showLoading()});
      // 這裡測試 token 是否正確
      await axios.put('/api/heroes/0', {name: 'test'}, {
        headers: {'X-Admin-Token': password}
      });

      adminToken.value = password;
      localStorage.setItem('adminToken', password);
      isManageMode.value = true;
      Swal.fire({
        icon: 'success',
        title: '驗證成功',
        timer: 1000,
        showConfirmButton: false
      });
    }
    catch (error)
    {
      Swal.fire({
        icon: 'error',
        title: '驗證失敗',
        text: '密碼錯誤！'
      });
      localStorage.removeItem('adminToken');
    }
  }
};

const addHero = async () => {
  const result = await Swal.fire({
    title: '新增英雄',
    input: 'text',
    inputLabel: '請輸入英雄名稱',
    showCancelButton: true,
    confirmButtonText: '新增',
    confirmButtonColor: '#10B981',
    inputValidator: (value) => {
      if (!value) return '名稱不能為空！'
    }
  });

  if (!result.isConfirmed) return;

  try
  {
    Swal.fire({
      title: '新增中...',
      didOpen: () => Swal.showLoading()
    });
    await axios.post('/api/heroes', {name: result.value});
    Swal.fire({
      icon: 'success',
      title: '新增成功',
      timer: 1000,
      showConfirmButton: false
    });

    fetchHeroes(true); // 觸發遮罩更新
  }
  catch (error)
  {
    Swal.fire({
      icon: 'error',
      title: '新增失敗',
      text: '名稱過長或網路錯誤'
    });
  }
};

const editHero = async (hero) => {
  const result = await Swal.fire({
    title: '編輯英雄名稱',
    input: 'text',
    inputValue: hero.name,
    showCancelButton: true,
    confirmButtonText: '儲存',
    inputValidator: (value) => {
      if (!value) return '名稱不能為空！'
    }
  });

  if (!result.isConfirmed || result.value === hero.name) return;

  try
  {
    Swal.fire({
      title: '更新中...',
      didOpen: () => Swal.showLoading()
    });
    await axios.put(`/api/heroes/${hero.id}`, {name: result.value});
    Swal.fire({
      icon: 'success',
      title: '更新成功',
      timer: 1000,
      showConfirmButton: false
    });

    fetchHeroes(true); // 觸發遮罩更新
  }
  catch (error)
  {
    Swal.fire({
      icon: 'error',
      title: '更新失敗',
      text: '請稍後再試'
    });
  }
};

const deleteHero = (hero) => {
  Swal.fire({
    title: `確定要刪除 【 ${hero.name} 】嗎？`,
    icon: 'warning',
    showCancelButton: true,
    confirmButtonColor: '#d33',
    confirmButtonText: '是的，刪除它！',
  }).then(async (result) => {
    if (result.isConfirmed)
    {
      try
      {
        await axios.delete(`/api/heroes/${hero.id}`);
        Swal.fire({
          icon: 'success',
          title: '已刪除',
          timer: 1000,
          showConfirmButton: false
        });

        fetchHeroes(true); // 觸發遮罩更新
      }
      catch (error)
      {
        Swal.fire('刪除失敗', '請稍後再試', 'error');
      }
    }
  });
};

onMounted(() => {
  fetchHeroes();
  if (adminToken.value) isManageMode.value = true;
});
</script>`