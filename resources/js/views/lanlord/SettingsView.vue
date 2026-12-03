<script setup>
import { ref, onMounted } from 'vue';
import api from '../../api/axios';
import { showToast, showAlert } from '../../utils/swal';
import { Settings, User, Building, CreditCard, Lock, Save, Image as ImageIcon } from 'lucide-vue-next';

const form = ref({
  name: '',
  email: '',
  phone_number: '',
  company_name: '',
  company_address: '',
  midtrans_server_key: '',
  midtrans_client_key: '',
  midtrans_is_production: false,
  password: '',
  password_confirmation: '',
});

const logoFile = ref(null);
const logoPreview = ref(null);
const midtransCredentialsConfigured = ref({
  serverKey: false,
  clientKey: false,
});
const loading = ref(false);
const saving = ref(false);

const fetchSettings = async () => {
  loading.value = true;
  try {
    const { data } = await api.get('/settings');
    if (data && data.data) {
      form.value.name = data.data.name || '';
      form.value.email = data.data.email || '';
      form.value.phone_number = data.data.phone_number || '';
      form.value.company_name = data.data.company_name || '';
      form.value.company_address = data.data.company_address || '';
      midtransCredentialsConfigured.value = {
        serverKey: Boolean(data.data.midtrans_server_key_configured),
        clientKey: Boolean(data.data.midtrans_client_key_configured),
      };
      form.value.midtrans_is_production = Boolean(data.data.midtrans_is_production);

      if (data.data.logo_path) {
        logoPreview.value = data.data.logo_path.startsWith('http')
          ? data.data.logo_path
          : `/storage/${data.data.logo_path}`;
      }
    }
  } catch (error) {
    console.error('Gagal memuat pengaturan:', error);
    showAlert('error', 'Gagal!', 'Gagal memuat data pengaturan.');
  } finally {
    loading.value = false;
  }
};

const handleLogoChange = (event) => {
  const file = event.target.files[0];
  if (file) {
    logoFile.value = file;
    logoPreview.value = URL.createObjectURL(file);
  }
};

const updateSettings = async () => {
  saving.value = true;
  try {
    const formData = new FormData();
    formData.append('name', form.value.name);
    formData.append('email', form.value.email);
    formData.append('phone_number', form.value.phone_number || '');
    formData.append('company_name', form.value.company_name || '');
    formData.append('company_address', form.value.company_address || '');
    formData.append('midtrans_server_key', form.value.midtrans_server_key.trim());
    formData.append('midtrans_client_key', form.value.midtrans_client_key.trim());
    formData.append('midtrans_is_production', form.value.midtrans_is_production ? 1 : 0);

    if (form.value.password) {
      formData.append('password', form.value.password);
      formData.append('password_confirmation', form.value.password_confirmation);
    }

    if (logoFile.value) {
      formData.append('logo', logoFile.value);
    }

    // Menggunakan _method PUT karena Laravel terkadang memerlukan trik ini untuk multipart/form-data
    formData.append('_method', 'PUT');

    await api.post('/settings', formData, {
      headers: {
        'Content-Type': 'multipart/form-data',
      },
    });

    showToast('success', 'Pengaturan dan logo berhasil disimpan.');
    form.value.password = '';
    form.value.password_confirmation = '';
    logoFile.value = null;
    fetchSettings();
  } catch (error) {
    console.error('Gagal menyimpan pengaturan:', error);
    showAlert('error', 'Gagal!', error.response?.data?.message || 'Terjadi kesalahan validasi.');
  } finally {
    saving.value = false;
  }
};

onMounted(() => {
  fetchSettings();
});
</script>

<template>
  <div class="space-y-6 max-w-4xl mx-auto">
    <!-- Header -->
    <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm flex items-center justify-between">
      <div>
        <h1 class="text-xl font-bold text-slate-800 flex items-center gap-2">
          <Settings class="w-6 h-6 text-blue-600" /> Pengaturan Sistem & Akun
        </h1>
        <p class="text-xs text-slate-500 mt-0.5">Kelola informasi profil, logo bisnis properti, dan kunci API Midtrans.</p>
      </div>
    </div>

    <div v-if="loading" class="text-center py-12 text-slate-400">Memuat pengaturan...</div>

    <form v-else @submit.prevent="updateSettings" class="space-y-6">

      <!-- 1. Informasi Profil Akun -->
      <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-4">
        <h2 class="text-sm font-bold text-slate-800 uppercase tracking-wider flex items-center gap-2 border-b pb-2">
          <User class="w-4 h-4 text-blue-600" /> Informasi Akun Pemilik
        </h2>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
          <div>
            <label class="block font-semibold text-slate-600 mb-1">Nama Lengkap</label>
            <input v-model="form.name" type="text" required class="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none" />
          </div>
          <div>
            <label class="block font-semibold text-slate-600 mb-1">Email</label>
            <input v-model="form.email" type="email" required class="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none" />
          </div>
          <div>
            <label class="block font-semibold text-slate-600 mb-1">No. Handphone / WhatsApp</label>
            <input v-model="form.phone_number" type="text" class="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none" />
          </div>
        </div>
      </div>

      <!-- 2. Profil Bisnis Properti & Logo -->
      <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-4">
        <h2 class="text-sm font-bold text-slate-800 uppercase tracking-wider flex items-center gap-2 border-b pb-2">
          <Building class="w-4 h-4 text-emerald-600" /> Profil Bisnis & Logo Properti
        </h2>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
          <div>
            <label class="block font-semibold text-slate-600 mb-1">Nama Bisnis / Kost / Kontrakan</label>
            <input v-model="form.company_name" type="text" placeholder="Contoh: Kost Eksklusif Maju Jaya" class="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none" />
          </div>

          <div class="md:col-span-2">
            <label class="block font-semibold text-slate-600 mb-1">Alamat Kantor / Bisnis</label>
            <textarea v-model="form.company_address" rows="2" class="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none"></textarea>
          </div>

          <!-- Upload Logo Section -->
          <div class="md:col-span-2 pt-2">
            <label class="block font-semibold text-slate-600 mb-2">Logo Perusahaan / Properti</label>
            <div class="flex items-center gap-4">
              <div class="w-16 h-16 rounded-xl border border-slate-200 bg-slate-50 flex items-center justify-center overflow-hidden shrink-0 shadow-inner">
                <img v-if="logoPreview" :src="logoPreview" alt="Logo Preview" class="w-full h-full object-cover" />
                <ImageIcon v-else class="w-6 h-6 text-slate-300" />
              </div>
              <div class="flex-1">
                <input type="file" @change="handleLogoChange" accept="image/png, image/jpeg, image/jpg" class="block w-full text-xs text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-150 transition cursor-pointer" />
                <span class="text-[10px] text-slate-400 mt-1 block">Format yang didukung: PNG, JPG, JPEG (Maks. 2MB)</span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- 3. Integrasi Payment Gateway (Midtrans) -->
      <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-4">
        <h2 class="text-sm font-bold text-slate-800 uppercase tracking-wider flex items-center gap-2 border-b pb-2">
          <CreditCard class="w-4 h-4 text-indigo-600" /> Integrasi Payment Gateway (Midtrans)
        </h2>
        <div class="grid grid-cols-1 gap-4 text-xs">
          <div>
            <label class="block font-semibold text-slate-600 mb-1">Server Key</label>
            <input v-model="form.midtrans_server_key" type="password" :placeholder="midtransCredentialsConfigured.serverKey ? 'Kunci tersimpan — isi hanya untuk mengganti' : 'SB-Mid-server-xxxx...'" class="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none font-mono" />
            <span v-if="midtransCredentialsConfigured.serverKey" class="text-[10px] text-amber-700">Server Key tersimpan. Kosongkan lalu simpan untuk menghapusnya.</span>
          </div>
          <div>
            <label class="block font-semibold text-slate-600 mb-1">Client Key</label>
            <input v-model="form.midtrans_client_key" type="password" :placeholder="midtransCredentialsConfigured.clientKey ? 'Kunci tersimpan — isi hanya untuk mengganti' : 'SB-Mid-client-xxxx...'" class="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none font-mono" />
            <span v-if="midtransCredentialsConfigured.clientKey" class="text-[10px] text-amber-700">Client Key tersimpan. Kosongkan lalu simpan untuk menghapusnya.</span>
          </div>
          <div class="flex items-center gap-2 pt-2">
            <input v-model="form.midtrans_is_production" type="checkbox" id="production_mode" class="w-4 h-4 text-blue-600 border-slate-300 rounded focus:ring-blue-500" />
            <label for="production_mode" class="font-semibold text-slate-700 cursor-pointer">Aktifkan Mode Produksi (Live Midtrans)</label>
          </div>
        </div>
      </div>

      <!-- 4. Ganti Password -->
      <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-4">
        <h2 class="text-sm font-bold text-slate-800 uppercase tracking-wider flex items-center gap-2 border-b pb-2">
          <Lock class="w-4 h-4 text-rose-600" /> Keamanan (Ganti Password)
        </h2>
        <p class="text-[11px] text-slate-400">Kosongkan jika tidak ingin mengubah password.</p>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
          <div>
            <label class="block font-semibold text-slate-600 mb-1">Password Baru</label>
            <input v-model="form.password" type="password" placeholder="Minimal 6 karakter" class="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none" />
          </div>
          <div>
            <label class="block font-semibold text-slate-600 mb-1">Konfirmasi Password Baru</label>
            <input v-model="form.password_confirmation" type="password" placeholder="Ulangi password baru" class="w-full p-2.5 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none" />
          </div>
        </div>
      </div>

      <!-- Tombol Simpan -->
      <div class="flex justify-end">
        <button
          type="submit"
          :disabled="saving"
          class="px-6 py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs rounded-xl shadow-md transition flex items-center gap-2 cursor-pointer disabled:opacity-50"
        >
          <Save class="w-4 h-4" /> {{ saving ? 'Menyimpan...' : 'Simpan Perubahan' }}
        </button>
      </div>
    </form>
  </div>
</template>
