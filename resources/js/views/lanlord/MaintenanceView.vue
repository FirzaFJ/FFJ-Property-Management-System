<script setup>
import { ref, computed, onMounted } from 'vue';
import api from '../../api/axios';
import Swal from 'sweetalert2';
import { showToast, showAlert, showConfirm } from '../../utils/swal';
import { Wrench, Building2, User, Image as ImageIcon, Trash2, CheckCircle, Clock, AlertCircle, Search, X } from 'lucide-vue-next';

const maintenanceList = ref([]);
const loading = ref(false);
const activeFilter = ref(['Open', 'In Progress', 'Resolved']);
const searchQuery = ref('');

// Modal Preview Foto
const showImageModal = ref(false);
const selectedImageUrl = ref('');

const fetchMaintenance = async () => {
  loading.value = true;
  try {
    const { data } = await api.get('/maintenance', {
      params: { statuses: activeFilter.value }
    });
    maintenanceList.value = data.data;
  } catch (error) {
    console.error('Gagal memuat data perbaikan:', error);
  } finally {
    loading.value = false;
  }
};

const filteredMaintenance = computed(() => {
  if (!searchQuery.value) return maintenanceList.value;

  const query = searchQuery.value.toLowerCase().trim();
  return maintenanceList.value.filter(item => {
    const title = item.title?.toLowerCase() || '';
    const tenantName = item.tenant?.name?.toLowerCase() || '';
    const unitNumber = item.unit?.unit_number?.toLowerCase() || '';
    const propertyName = item.unit?.property?.name?.toLowerCase() || '';

    return title.includes(query) ||
           tenantName.includes(query) ||
           unitNumber.includes(query) ||
           propertyName.includes(query);
  });
});

const toggleFilter = (status) => {
  const index = activeFilter.value.indexOf(status);
  if (index > -1) {
    if (activeFilter.value.length > 1) {
      activeFilter.value.splice(index, 1);
    }
  } else {
    activeFilter.value.push(status);
  }
  fetchMaintenance();
};

const isFilterActive = (status) => {
  return activeFilter.value.includes(status);
};

const updateStatus = async (id, newStatus) => {
  try {
    await api.put(`/maintenance/${id}/status`, { status: newStatus });
    showToast('success', `Status berhasil diubah menjadi ${newStatus}`);
    fetchMaintenance();
  } catch (error) {
    console.error('Gagal ubah status:', error);
    showAlert('error', 'Gagal!', error.response?.data?.message || 'Terjadi kesalahan.');
  }
};

const deleteMaintenance = async (id) => {
  const confirmed = await showConfirm(
    'Hapus Laporan?',
    'Laporan perbaikan ini akan dihapus permanen dari sistem.'
  );

  if (confirmed) {
    try {
      await api.delete(`/maintenance/${id}`);
      showToast('success', 'Laporan perbaikan berhasil dihapus.');
      fetchMaintenance();
    } catch (error) {
      console.error('Gagal menghapus laporan:', error);
      showAlert('error', 'Gagal!', error.response?.data?.message || 'Terjadi kesalahan.');
    }
  }
};

const openImageModal = (path) => {
  // Sesuaikan base URL storage backend Anda jika diperlukan
  selectedImageUrl.value = path.startsWith('http') ? path : `/storage/${path}`;
  showImageModal.value = true;
};

const getStatusBadge = (status) => {
  switch (status) {
    case 'Open':
      return 'bg-amber-100 text-amber-800 border-amber-300';
    case 'In Progress':
      return 'bg-blue-100 text-blue-800 border-blue-300';
    case 'Resolved':
      return 'bg-emerald-100 text-emerald-800 border-emerald-300';
    default:
      return 'bg-slate-100 text-slate-700 border-slate-300';
  }
};

onMounted(() => {
  fetchMaintenance();
});
</script>

<template>
  <div class="space-y-6">
    <!-- Header & Filter -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
      <div>
        <h1 class="text-xl font-bold text-slate-800 flex items-center gap-2">
          <Wrench class="w-6 h-6 text-blue-600" /> Pusat Perbaikan (Maintenance)
        </h1>
        <p class="text-xs text-slate-500 mt-0.5">Kelola dan pantau laporan kendala fasilitas dari para penyewa.</p>
      </div>

      <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 w-full sm:w-auto">
        <!-- Search Input -->
        <div class="relative">
          <span class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none text-slate-400">
            <Search class="w-4 h-4" />
          </span>
          <input
            v-model="searchQuery"
            type="text"
            placeholder="Cari kendala, unit, penyewa..."
            class="w-full sm:w-64 pl-9 pr-4 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 transition"
          />
        </div>

        <!-- Filter Status Buttons -->
        <div class="flex flex-wrap gap-1.5">
          <button
            v-for="status in ['Open', 'In Progress', 'Resolved']"
            :key="status"
            @click="toggleFilter(status)"
            :class="[
              'px-3 py-1.5 text-xs font-semibold rounded-lg transition border',
              isFilterActive(status)
                ? 'bg-blue-600 text-white border-blue-600 shadow-sm'
                : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100'
            ]"
          >
            {{ status }}
          </button>
        </div>
      </div>
    </div>

    <!-- Tabel Data -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden p-6">
      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
          <thead>
            <tr class="bg-slate-50 border-b border-slate-200 text-slate-400 uppercase text-[10px] tracking-wider font-bold">
              <th class="p-3">Kendala / Judul</th>
              <th class="p-3">Unit / Properti</th>
              <th class="p-3">Penyewa</th>
              <th class="p-3">Foto</th>
              <th class="p-3">Status</th>
              <th class="p-3 text-center">Aksi / Ubah Status</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 text-xs text-slate-700">
            <tr v-if="loading">
              <td colspan="6" class="p-8 text-center text-slate-400">Memuat data perbaikan...</td>
            </tr>
            <tr v-else-if="filteredMaintenance.length === 0">
              <td colspan="6" class="p-8 text-center text-slate-400">Tidak ada laporan perbaikan ditemukan.</td>
            </tr>
            <tr v-for="item in filteredMaintenance" :key="item.id" class="hover:bg-slate-50/50 transition">
              <td class="p-3 align-top">
                <div class="font-bold text-slate-800 text-sm">{{ item.title }}</div>
                <div class="text-slate-500 text-[11px] mt-0.5 line-clamp-2">{{ item.description }}</div>
              </td>
              <td class="p-3 align-top">
                <div class="font-semibold text-blue-700 flex items-center gap-1">
                  <Building2 class="w-3.5 h-3.5" /> Unit {{ item.unit?.unit_number }}
                </div>
                <div class="text-[10px] text-slate-500 mt-0.5">{{ item.unit?.property?.name }}</div>
              </td>
              <td class="p-3 align-top">
                <div class="font-medium text-slate-800 flex items-center gap-1">
                  <User class="w-3.5 h-3.5 text-emerald-600" /> {{ item.tenant?.name }}
                </div>
                <div class="text-[10px] text-slate-400">{{ item.tenant?.phone_number || '-' }}</div>
              </td>
              <td class="p-3 align-top">
                <button
                  v-if="item.image_path"
                  @click="openImageModal(item.image_path)"
                  class="inline-flex items-center gap-1 px-2.5 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg text-[10px] font-bold transition"
                >
                  <ImageIcon class="w-3.5 h-3.5 text-blue-600" /> Lihat Foto
                </button>
                <span v-else class="text-slate-400 text-[11px] italic">Tanpa foto</span>
              </td>
              <td class="p-3 align-top">
                <span :class="['px-2.5 py-1 rounded-full text-[10px] font-bold border inline-block', getStatusBadge(item.status)]">
                  {{ item.status }}
                </span>
              </td>
              <td class="p-3 align-top text-center">
                <div class="flex items-center justify-center gap-1.5 flex-wrap">
                  <!-- Tombol Ubah Status -->
                  <select
                    :value="item.status"
                    @change="updateStatus(item.id, $event.target.value)"
                    class="px-2 py-1 text-[11px] border border-slate-300 rounded-lg focus:outline-none focus:ring-1 focus:ring-blue-500 bg-white"
                  >
                    <option value="Open">Open</option>
                    <option value="In Progress">In Progress</option>
                    <option value="Resolved">Resolved</option>
                  </select>

                  <!-- Tombol Hapus -->
                  <button
                    @click="deleteMaintenance(item.id)"
                    class="p-1.5 bg-rose-600 text-white rounded-lg hover:bg-rose-700 transition shadow-sm"
                    title="Hapus Laporan"
                  >
                    <Trash2 class="w-3.5 h-3.5" />
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- MODAL PREVIEW FOTO -->
    <div v-if="showImageModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4 z-50">
      <div class="bg-white rounded-2xl p-4 w-full max-w-md shadow-xl space-y-3 relative">
        <div class="flex justify-between items-center border-b pb-2">
          <h4 class="font-bold text-sm text-slate-800">Lampiran Foto Kendala</h4>
          <button @click="showImageModal = false" class="text-slate-400 hover:text-slate-600">
            <X class="w-5 h-5" />
          </button>
        </div>
        <div class="flex justify-center bg-slate-100 rounded-xl overflow-hidden max-h-[70vh]">
          <img :src="selectedImageUrl" alt="Foto Kerusakan" class="object-contain max-h-[65vh] w-full" />
        </div>
      </div>
    </div>
  </div>
</template>
