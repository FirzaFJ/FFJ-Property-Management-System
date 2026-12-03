<script setup>
import { ref, onMounted } from 'vue';
import api from '../../api/axios';
import { formatIndonesianDate } from '../utils/date';
import { loadMidtransSnap } from '../utils/midtrans';

const invoices = ref([]);
const loading = ref(false);
const activeFilter = ref('ALL');

const fetchInvoices = async () => {
  loading.value = true;
  try {
    const { data } = await api.get('/invoices', {
      params: { status: activeFilter.value }
    });
    invoices.value = data.data;
  } catch (error) {
    console.error('Gagal mengambil daftar tagihan:', error);
  } finally {
    loading.value = false;
  }
};

const filterByStatus = (status) => {
  activeFilter.value = status;
  fetchInvoices();
};

// Modul pemanggilan Midtrans Snap
const payInvoice = async (invoice) => {
  try {
    // Meminta token dari backend
    const { data } = await api.post(`/invoices/${invoice.id}/snap-token`);

    if (!data.snap_token) {
      alert("Gagal mendapatkan Snap Token dari server.");
      return;
    }

    const snap = await loadMidtransSnap({
      clientKey: data.client_key,
      isProduction: data.is_production,
    });
    if (snap) {
      snap.pay(data.snap_token, {
        onSuccess: function (result) {
          alert("Pembayaran berhasil!");
          fetchInvoices();
        },
        onPending: function (result) {
          alert("Menunggu pembayaran...");
          fetchInvoices();
        },
        onError: function (result) {
          alert("Pembayaran gagal!");
        },
        onClose: function () {
          console.log('User menutup popup pembayaran');
        }
      });
    } else {
      alert("Midtrans SDK gagal dimuat.");
    }
  } catch (error) {
    console.error('Error bayar:', error);
    const msg = error.response?.data?.message || error.message || "Terjadi kesalahan saat memproses pembayaran.";
    alert(msg);
  }
};

const getStatusBadge = (status) => {
  switch (status) {
    case 'PAID':
      return 'bg-emerald-100 text-emerald-800 border-emerald-300';
    case 'UNPAID':
      return 'bg-rose-100 text-rose-800 border-rose-300';
    case 'EXPIRED':
      return 'bg-slate-100 text-slate-700 border-slate-300';
    default:
      return 'bg-amber-100 text-amber-800 border-amber-300';
  }
};

onMounted(() => {
  fetchInvoices();
});
</script>

<template>
  <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 mt-8">
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6">
      <div>
        <h3 class="text-lg font-bold text-slate-800">Daftar Tagihan & Pembayaran</h3>
        <p class="text-xs text-slate-500">Kelola invoice bulanan dan status pembayaran penyewa.</p>
      </div>

      <!-- Filter Status -->
      <div class="flex gap-2">
        <button
          v-for="status in ['ALL', 'UNPAID', 'PAID', 'EXPIRED']"
          :key="status"
          @click="filterByStatus(status)"
          :class="[
            'px-3 py-1.5 text-xs font-semibold rounded-lg transition',
            activeFilter === status
              ? 'bg-blue-600 text-white'
              : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
          ]"
        >
          {{ status }}
        </button>
      </div>
    </div>

    <!-- Table -->
    <div class="overflow-x-auto">
      <table class="w-full text-left border-collapse">
        <thead>
          <tr class="bg-slate-50 border-b border-slate-200 text-xs font-semibold text-slate-600 uppercase">
            <th class="p-3">No. Invoice</th>
            <th class="p-3">Unit / Properti</th>
            <th class="p-3">Penyewa</th>
            <th class="p-3">Jumlah</th>
            <th class="p-3">Jatuh Tempo</th>
            <th class="p-3">Status</th>
            <th class="p-3 text-center">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 text-sm">
          <tr v-if="loading">
            <td colspan="7" class="p-6 text-center text-slate-400">Memuat data tagihan...</td>
          </tr>
          <tr v-else-if="invoices.length === 0">
            <td colspan="7" class="p-6 text-center text-slate-400">Tidak ada tagihan ditemukan.</td>
          </tr>
          <tr v-for="inv in invoices" :key="inv.id" class="hover:bg-slate-50/80 transition">
            <td class="p-3 font-mono font-bold text-slate-700">{{ inv.invoice_number }}</td>
            <td class="p-3">
              <span class="font-semibold">{{ inv.lease?.unit?.unit_number }}</span>
              <span class="text-xs text-slate-500 block">{{ inv.lease?.unit?.property?.name }}</span>
            </td>
            <td class="p-3 font-medium">{{ inv.lease?.tenant?.name }}</td>
            <td class="p-3 font-semibold text-slate-800">
              Rp {{ Number(Number(inv.amount || 0) + Number(inv.penalty_amount || 0)).toLocaleString('id-ID') }}
            </td>
            <td class="p-3 text-xs text-slate-600">{{ formatIndonesianDate(inv.due_date) }}</td>
            <td class="p-3">
              <span :class="['px-2.5 py-1 rounded-full text-[11px] font-bold border', getStatusBadge(inv.status)]">
                {{ inv.status }}
              </span>
            </td>
            <td class="p-3 text-center">
              <button
                v-if="inv.status === 'UNPAID'"
                @click="payInvoice(inv)"
                class="px-3 py-1.5 bg-emerald-600 text-white text-xs font-semibold rounded-lg hover:bg-emerald-700 transition shadow-sm"
              >
                Bayar Sekarang
              </button>
              <span v-else class="text-xs text-slate-400 font-medium">-</span>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
