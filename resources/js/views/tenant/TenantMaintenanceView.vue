<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import api from '../../api/axios';
import { showToast } from '../../utils/swal';
import { AlertCircle, Building2, Plus, Wrench, X } from 'lucide-vue-next';

const requests = ref([]);
const activeLeases = ref([]);
const loading = ref(true);
const saving = ref(false);
const isReportModalOpen = ref(false);
const loadError = ref('');
const formError = ref('');
const page = ref(1);
const lastPage = ref(1);
const form = reactive({
  unit_id: '',
  title: '',
  description: '',
});

const hasActiveLease = computed(() => activeLeases.value.length > 0);

const closeReportModal = () => {
  if (!saving.value) {
    isReportModalOpen.value = false;
  }
};

const handleModalEscape = () => {
  if (isReportModalOpen.value) {
    closeReportModal();
  }
};

const fetchMaintenance = async (requestedPage = 1) => {
  loading.value = true;
  loadError.value = '';

  try {
    const { data } = await api.get('/tenant/maintenance', {
      params: { page: requestedPage },
    });
    const payload = data.data;
    activeLeases.value = payload.active_leases;
    requests.value = payload.requests.data;
    page.value = payload.requests.current_page;
    lastPage.value = payload.requests.last_page;

    if (!form.unit_id && activeLeases.value.length) {
      form.unit_id = String(activeLeases.value[0].unit_id);
    }
  } catch (error) {
    console.error('Gagal memuat laporan perbaikan:', error);
    loadError.value = error.response?.data?.message || 'Laporan perbaikan gagal dimuat. Coba lagi.';
  } finally {
    loading.value = false;
  }
};

const submitRequest = async () => {
  saving.value = true;
  formError.value = '';

  try {
    await api.post('/tenant/maintenance', {
      ...form,
      unit_id: Number(form.unit_id),
    });
    form.title = '';
    form.description = '';
    isReportModalOpen.value = false;
    await fetchMaintenance(1);
    showToast('success', 'Laporan perbaikan berhasil dikirim.');
  } catch (error) {
    console.error('Gagal mengirim laporan perbaikan:', error);
    formError.value = error.response?.data?.message || 'Laporan gagal dikirim. Periksa isian lalu coba lagi.';
  } finally {
    saving.value = false;
  }
};

const statusClass = (status) => ({
  Open: 'bg-amber-100 text-amber-800 border-amber-300',
  'In Progress': 'bg-blue-100 text-blue-800 border-blue-300',
  Resolved: 'bg-emerald-100 text-emerald-800 border-emerald-300',
}[status] || 'bg-slate-100 text-slate-700 border-slate-300');

onMounted(() => fetchMaintenance());
</script>

<template>
  <div class="w-full space-y-6" @keydown.esc="handleModalEscape">
    <header class="bg-white p-5 sm:p-6 rounded-2xl border border-slate-200 shadow-sm flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-xl font-bold text-slate-800 flex items-center gap-2">
          <Wrench class="w-6 h-6 text-blue-600 shrink-0" /> Laporan Perbaikan
        </h1>
        <p class="text-xs text-slate-500 mt-1">Kirim kendala fasilitas kepada pengelola dan pantau perkembangannya.</p>
      </div>
      <button
        type="button"
        @click="isReportModalOpen = true"
        :disabled="loading"
        class="inline-flex items-center justify-center gap-2 rounded-xl bg-blue-600 px-4 py-2.5 text-xs font-bold text-white transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50 sm:shrink-0"
      >
        <Plus class="w-4 h-4" />
        Buat Laporan
      </button>
    </header>

    <div v-if="loading && !requests.length" class="text-center py-12 text-slate-400">
      Memuat laporan perbaikan...
    </div>

    <div v-else-if="loadError && !requests.length" class="bg-rose-50 border border-rose-200 rounded-2xl p-6 text-center space-y-3">
      <AlertCircle class="w-10 h-10 text-rose-500 mx-auto" />
      <p class="text-sm text-rose-800">{{ loadError }}</p>
      <button @click="fetchMaintenance()" class="px-4 py-2 bg-rose-600 text-white rounded-lg text-xs font-semibold">
        Coba Lagi
      </button>
    </div>

    <section class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-4">
      <h2 class="text-sm font-bold text-slate-800">Riwayat Laporan</h2>

      <p v-if="loading && requests.length" class="text-xs text-slate-400">Memperbarui riwayat...</p>
      <p v-else-if="loadError" class="text-xs text-rose-700">{{ loadError }}</p>
      <p v-else-if="requests.length === 0" class="text-xs text-slate-400 text-center py-6">
        Belum ada laporan perbaikan.
      </p>

      <div v-else class="space-y-3">
        <article v-for="item in requests" :key="item.id" class="p-4 bg-slate-50 border border-slate-200 rounded-xl">
          <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
            <div>
              <h3 class="text-xs font-bold text-slate-800">{{ item.title }}</h3>
              <p class="text-[11px] text-slate-500 mt-1">
                {{ item.unit?.property?.name }} — Unit {{ item.unit?.unit_number }}
              </p>
            </div>
            <span :class="['px-2.5 py-1 rounded-full text-[10px] font-bold border shrink-0', statusClass(item.status)]">
              {{ item.status }}
            </span>
          </div>
          <p class="text-xs text-slate-600 mt-3 whitespace-pre-line">{{ item.description }}</p>
        </article>
      </div>

      <div v-if="lastPage > 1" class="flex justify-center items-center gap-3 pt-2">
        <button
          @click="fetchMaintenance(page - 1)"
          :disabled="page <= 1 || loading"
          class="px-3 py-2 border border-slate-300 rounded-lg text-xs disabled:opacity-40"
        >
          Sebelumnya
        </button>
        <span class="text-xs text-slate-500">Halaman {{ page }} dari {{ lastPage }}</span>
        <button
          @click="fetchMaintenance(page + 1)"
          :disabled="page >= lastPage || loading"
          class="px-3 py-2 border border-slate-300 rounded-lg text-xs disabled:opacity-40"
        >
          Berikutnya
        </button>
      </div>
    </section>

    <div
      v-if="isReportModalOpen"
      class="fixed inset-0 z-[60] flex items-end justify-center bg-slate-950/50 p-0 backdrop-blur-sm sm:items-center sm:p-4"
      @click.self="closeReportModal"
      @keydown.esc.stop="handleModalEscape"
    >
      <section
        role="dialog"
        aria-modal="true"
        aria-labelledby="maintenance-modal-title"
        class="max-h-[90vh] w-full overflow-y-auto rounded-t-2xl bg-white p-5 shadow-2xl sm:max-w-xl sm:rounded-2xl sm:p-6"
      >
        <div class="mb-5 flex items-start justify-between gap-4">
          <div>
            <h2 id="maintenance-modal-title" class="flex items-center gap-2 text-base font-bold text-slate-800">
              <Building2 class="h-5 w-5 text-emerald-600" /> Buat Laporan Baru
            </h2>
            <p class="mt-1 text-xs text-slate-500">Jelaskan kendala fasilitas yang perlu ditangani.</p>
          </div>
          <button
            type="button"
            @click="closeReportModal"
            :disabled="saving"
            aria-label="Tutup form laporan"
            class="rounded-lg p-2 text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 disabled:opacity-50"
          >
            <X class="h-5 w-5" />
          </button>
        </div>

        <p v-if="!hasActiveLease" class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
          Anda belum memiliki sewa aktif. Laporan perbaikan hanya dapat dikirim untuk unit yang sedang disewa.
        </p>

        <form v-else @submit.prevent="submitRequest" class="space-y-4">
          <label class="block space-y-1 text-xs font-semibold text-slate-600">
            <span>Unit</span>
            <select v-model="form.unit_id" required class="w-full rounded-xl border border-slate-200 bg-slate-50 p-2.5">
              <option v-for="lease in activeLeases" :key="lease.id" :value="String(lease.unit_id)">
                {{ lease.unit?.property?.name }} — Unit {{ lease.unit?.unit_number }}
              </option>
            </select>
          </label>

          <label class="block space-y-1 text-xs font-semibold text-slate-600">
            <span>Judul Kendala</span>
            <input v-model.trim="form.title" required maxlength="255" class="w-full rounded-xl border border-slate-200 bg-slate-50 p-2.5" />
          </label>

          <label class="block space-y-1 text-xs font-semibold text-slate-600">
            <span>Deskripsi</span>
            <textarea v-model.trim="form.description" required maxlength="5000" rows="4" class="w-full rounded-xl border border-slate-200 bg-slate-50 p-2.5"></textarea>
          </label>

          <p v-if="formError" class="text-xs text-rose-700">{{ formError }}</p>
          <div class="flex flex-col-reverse gap-2 pt-1 sm:flex-row sm:justify-end">
            <button
              type="button"
              @click="closeReportModal"
              :disabled="saving"
              class="rounded-xl border border-slate-300 px-5 py-2.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:opacity-50"
            >
              Batal
            </button>
            <button
              type="submit"
              :disabled="saving"
              class="rounded-xl bg-blue-600 px-5 py-2.5 text-xs font-bold text-white transition hover:bg-blue-700 disabled:opacity-50"
            >
              {{ saving ? 'Mengirim...' : 'Kirim Laporan' }}
            </button>
          </div>
        </form>
      </section>
    </div>
  </div>
</template>
