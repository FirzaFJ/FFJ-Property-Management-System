<script setup>
import { ref } from 'vue';
import { useAuthStore } from '../stores/authStore';
import { useRouter } from 'vue-router';

const email = ref('');
const password = ref('');
const errorMessage = ref('');
const isSubmitting = ref(false);
const authStore = useAuthStore();
const router = useRouter();

const handleLogin = async () => {
  if (isSubmitting.value) return;
  isSubmitting.value = true;

  try {
    errorMessage.value = '';

    // Menangkap data user yang dikembalikan oleh store
    const loggedInUser = await authStore.login(email.value, password.value);

    // Pengalihan halaman berdasarkan role
    if (loggedInUser.role === 'landlord') {
      router.push('/dashboard'); // Masuk panel Landlord
    } else if (loggedInUser.role === 'tenant') {
      router.push('/tenant/dashboard'); // Masuk panel Tenant / Penyewa
    } else {
      router.push('/dashboard');
    }

  } catch (error) {
    errorMessage.value = error.response?.status === 429
      ? 'Terlalu banyak percobaan masuk. Silakan tunggu satu menit lalu coba lagi.'
      : error.response?.data?.errors?.email?.[0] || 'Email atau password salah.';
  } finally {
    isSubmitting.value = false;
  }
};
</script>

<template>
  <div class="min-h-screen bg-slate-100 flex items-center justify-center p-4">
    <div class="max-w-md w-full bg-white rounded-xl shadow-md p-8">
      <h2 class="text-2xl font-bold text-slate-800 text-center mb-6">Login Sistem</h2>

      <div v-if="errorMessage" class="mb-4 p-3 bg-rose-100 text-rose-700 text-sm rounded-lg">
        {{ errorMessage }}
      </div>

      <form @submit.prevent="handleLogin" class="space-y-4">
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Email</label>
          <input v-model.trim="email" type="email" maxlength="255" required class="w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500 outline-none" />
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Password</label>
          <input v-model="password" type="password" maxlength="255" required class="w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500 outline-none" />
        </div>
        <button type="submit" :disabled="isSubmitting" class="w-full py-2.5 bg-blue-600 text-white font-semibold rounded-lg hover:bg-blue-700 transition disabled:opacity-50">
        {{ isSubmitting ? 'Memeriksa...' : 'Masuk' }}
        </button>
      </form>
    </div>
  </div>
</template>
