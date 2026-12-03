import { defineStore } from 'pinia';
import { ref } from 'vue';
import api from '../api/axios';

export const useAuthStore = defineStore('auth', () => {
  const user = ref(null);
  const token = ref(localStorage.getItem('token') || null);

  const login = async (email, password) => {
    try {
      // Ambil CSRF Cookie Sanctum terlebih dahulu
      await api.get('/sanctum/csrf-cookie');

      // Request login
      const { data } = await api.post('/login', { email, password });
      token.value = data.token;
      user.value = data.user;
      localStorage.setItem('token', data.token);
      localStorage.setItem('user', JSON.stringify(data.user));

      // Kembalikan objek user agar bisa dibaca komponen (untuk cek role)
      return data.user;
    } catch (error) {
      console.error('Login failed:', error.response?.data || error.message);
      throw error;
    }
  };

  const fetchUser = async () => {
    try {
      const { data } = await api.get('/user');
      user.value = data.data;
      localStorage.setItem('user', JSON.stringify(data.data));
    } catch (error) {
      await logout();
    }
  };

  const logout = async () => {
    try {
      if (token.value) {
        await api.post('/logout');
      }
    } catch (error) {
      console.error('Gagal mencabut token sesi:', error.response?.data || error.message);
    } finally {
      token.value = null;
      user.value = null;
      localStorage.removeItem('token');
      localStorage.removeItem('user');
    }
  };

  return { user, token, login, fetchUser, logout };
});
