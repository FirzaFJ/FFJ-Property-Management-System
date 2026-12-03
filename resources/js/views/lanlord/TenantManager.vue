<script setup>
import { ref, computed, onMounted } from 'vue';
import api from '../../api/axios';
import { Users, Phone, ShieldAlert, CreditCard, Building2, Search, CheckCircle2, AlertCircle, CheckCheck } from 'lucide-vue-next';
import { formatIndonesianDate } from '../../utils/date';

const tenants = ref([]);
const searchQuery = ref('');
const paymentFilters = ref(['paid', 'unpaid', 'complete', 'expired']);
const loading = ref(true);

const fetchTenants = async () => {
  try {
    const { data } = await api.get('/tenants/active');
    tenants.value = data.data || [];
  } catch (err) {
    console.error('Gagal memuat data penyewa:', err);
  } finally {
    loading.value = false;
  }
};

// Flatten data: Memecah setiap lease/unit milik tenant menjadi baris data tersendiri
// Sekaligus diurutkan berdasarkan lease terbaru (ID atau Tanggal mulai terbesar di atas)
const flattenedTenantRows = computed(() => {
  let rows = [];

  tenants.value.forEach(tenant => {
    if (tenant.leases && tenant.leases.length > 0) {
      tenant.leases.forEach(lease => {
        rows.push({
          tenantId: tenant.id,
          name: tenant.name,
          email: tenant.email,
          phone_number: tenant.phone_number,
          identity_card_number: tenant.identity_card_number,
          emergency_contact: tenant.emergency_contact,
          lease: lease,
        });
      });
    } else {
      // Jika tenant belum memiliki lease sama sekali
      rows.push({
        tenantId: tenant.id,
        name: tenant.name,
        email: tenant.email,
        phone_number: tenant.phone_number,
        identity_card_number: tenant.identity_card_number,
        emergency_contact: tenant.emergency_contact,
        lease: null,
      });
    }
  });

  // Urutkan berdasarkan lease ID terbaru (atau start_date) di atas
  rows.sort((a, b) => {
    const idA = a.lease ? a.lease.id : 0;
    const idB = b.lease ? b.lease.id : 0;
    return idB - idA;
  });

  return rows;
});

// Filter data baris yang sudah di-flatten
const filteredRows = computed(() => {
  let result = flattenedTenantRows.value;

  // 1. Filter berdasarkan Pencarian (Nama / Email)
  if (searchQuery.value) {
    const query = searchQuery.value.toLowerCase();
    result = result.filter(row =>
      row.name.toLowerCase().includes(query) ||
      row.email.toLowerCase().includes(query)
    );
  }

  result = result.filter(row => {
    const lease = row.lease;
    if (!lease) return false;

    const isLeaseComplete = ['complete', 'completed'].includes(lease.status?.toLowerCase());
    const invoices = lease.invoices || [];

    return paymentFilters.value.some(status => {
      if (status === 'complete') return isLeaseComplete;
      if (status === 'paid') return invoices.some(isInvoicePaid);
      if (status === 'unpaid') {
        return invoices.length === 0
          ? !isLeaseComplete
          : invoices.some(invoice => invoice.status === 'UNPAID');
      }
      if (status === 'expired') return invoices.some(invoice => invoice.status === 'EXPIRED');

      return false;
    });
  });

  return result;
});

const togglePaymentFilter = (status) => {
  const index = paymentFilters.value.indexOf(status);

  if (index >= 0) {
    if (paymentFilters.value.length > 1) {
      paymentFilters.value.splice(index, 1);
    }

    return;
  }

  paymentFilters.value.push(status);
};

const isPaymentFilterActive = (status) => paymentFilters.value.includes(status);
const isInvoicePaid = (invoice) => ['PAID', 'COMPLETE'].includes(invoice.status);

onMounted(() => {
  fetchTenants();
});
</script>

<template>
  <div class="space-y-6">
    <!-- Header Halaman -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-white p-4 sm:p-6 rounded-2xl border border-slate-200 shadow-sm">
      <div>
        <h1 class="text-xl font-bold text-slate-800 flex items-center gap-2">
          <Users class="w-6 h-6 text-blue-600" /> Daftar Penyewa (Tenant)
        </h1>
        <p class="text-xs text-slate-500 mt-0.5">Kelola data diri, kontak darurat, unit, dan status pembayaran sewa.</p>
      </div>

      <!-- Filter & Search Bar -->
      <div class="flex flex-col sm:flex-row gap-2.5 w-full sm:w-auto">
        <div class="flex flex-wrap gap-2">
          <button
            v-for="filter in [
              { value: 'paid', label: 'Sudah Dibayar' },
              { value: 'unpaid', label: 'Belum Dibayar' },
              { value: 'complete', label: 'Selesai' },
              { value: 'expired', label: 'Expired' },
            ]"
            :key="filter.value"
            type="button"
            @click="togglePaymentFilter(filter.value)"
            :class="[
              'px-3 py-2 text-xs font-semibold rounded-xl transition border',
              isPaymentFilterActive(filter.value)
                ? 'bg-blue-600 text-white border-blue-600 shadow-sm'
                : 'bg-white text-slate-600 border-slate-300 hover:bg-slate-100'
            ]"
          >
            {{ filter.label }}
          </button>
        </div>

        <div class="relative w-full sm:w-64">
          <Search class="w-4 h-4 text-slate-400 absolute left-3 top-3" />
          <input
            v-model="searchQuery"
            type="text"
            placeholder="Cari nama atau email..."
            class="w-full pl-9 pr-4 py-2 text-xs border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500"
          />
        </div>
      </div>
    </div>

    <!-- Tampilan Kartu untuk Perangkat Kecil (Mobile) -->
    <div class="space-y-4 lg:hidden">
      <div v-if="loading" class="bg-white p-8 text-center text-sm text-slate-400 rounded-2xl border border-slate-200 shadow-sm">
        Memuat data penyewa...
      </div>
      <div v-else-if="filteredRows.length === 0" class="bg-white p-8 text-center text-sm text-slate-400 rounded-2xl border border-slate-200 shadow-sm">
        Belum ada data penyewa yang sesuai dengan filter.
      </div>

      <article
        v-for="(row, index) in filteredRows"
        :key="index"
        class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden p-4 space-y-3"
      >
        <div class="border-b border-slate-100 pb-2">
          <h2 class="font-bold text-sm text-slate-800">{{ row.name }}</h2>
          <p class="text-xs text-slate-500 mt-0.5">{{ row.email }}</p>
        </div>

        <div class="grid grid-cols-1 gap-2 text-xs text-slate-600">
          <div class="flex items-center gap-2"><Phone class="w-3.5 h-3.5 text-emerald-600 shrink-0" /> {{ row.phone_number || '-' }}</div>
          <div class="flex items-center gap-2"><CreditCard class="w-3.5 h-3.5 text-blue-600 shrink-0" /> NIK: {{ row.identity_card_number || '-' }}</div>
          <div class="flex items-center gap-2"><ShieldAlert class="w-3.5 h-3.5 text-rose-500 shrink-0" /> Darurat: {{ row.emergency_contact || 'Tidak ada' }}</div>
        </div>

        <div v-if="row.lease" class="rounded-xl border border-blue-100 bg-blue-50/50 p-3 space-y-2 text-xs">
          <div class="flex items-center gap-2 font-bold text-blue-700">
            <Building2 class="w-4 h-4" /> Unit {{ row.lease.unit?.unit_number || '-' }}
            <span class="text-[10px] font-normal text-slate-500">({{ row.lease.unit?.property?.name || '-' }})</span>
          </div>
          <div class="grid grid-cols-2 gap-2 text-slate-600">
            <div>Mulai: <span class="font-semibold">{{ formatIndonesianDate(row.lease.start_date) }}</span></div>
            <div>Selesai: <span class="font-semibold text-rose-600">{{ formatIndonesianDate(row.lease.end_date) }}</span></div>
          </div>
        </div>
      </article>
    </div>

    <!-- Tabel Data Penyewa (Desktop) - Per Unit Terpisah & Rapi -->
    <div class="hidden lg:block bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
          <thead>
            <tr class="bg-slate-50 border-b border-slate-200 text-slate-400 uppercase text-[10px] tracking-wider font-bold">
              <th class="p-4">Penyewa</th>
              <th class="p-4">Kontak & Identitas</th>
              <th class="p-4">Kontak Darurat</th>
              <th class="p-4">Unit Kamar</th>
              <th class="p-4">Periode Sewa</th>
              <th class="p-4">Status & Pembayaran</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 text-xs text-slate-700">
            <tr v-if="loading">
              <td colspan="6" class="p-8 text-center text-slate-400">Memuat data penyewa...</td>
            </tr>
            <tr v-else-if="filteredRows.length === 0">
              <td colspan="6" class="p-8 text-center text-slate-400">Belum ada data penyewa yang sesuai dengan filter.</td>
            </tr>
            <tr v-for="(row, index) in filteredRows" :key="index" class="hover:bg-slate-50/50 transition">
              <!-- Nama & Email -->
              <td class="p-4 align-top">
                <div class="font-bold text-slate-800 text-sm">{{ row.name }}</div>
                <div class="text-slate-400 text-[11px]">{{ row.email }}</div>
              </td>

              <!-- No HP & KTP -->
              <td class="p-4 align-top space-y-1">
                <div class="flex items-center gap-1.5 text-slate-600">
                  <Phone class="w-3.5 h-3.5 text-emerald-600" /> {{ row.phone_number || '-' }}
                </div>
                <div class="flex items-center gap-1.5 text-slate-500 text-[11px]">
                  <CreditCard class="w-3.5 h-3.5 text-blue-600" /> NIK: {{ row.identity_card_number || '-' }}
                </div>
              </td>

              <!-- Kontak Darurat -->
              <td class="p-4 align-top">
                <div class="flex items-center gap-1.5 text-slate-600">
                  <ShieldAlert class="w-3.5 h-3.5 text-rose-500" />
                  <span class="font-medium">{{ row.emergency_contact || 'Tidak ada' }}</span>
                </div>
              </td>

              <!-- Unit & Properti -->
              <td class="p-4 align-top">
                <div v-if="row.lease" class="bg-blue-50 border border-blue-100 p-2.5 rounded-xl">
                  <div class="font-bold text-blue-700 flex items-center gap-1">
                    <Building2 class="w-3.5 h-3.5" /> Unit {{ row.lease.unit?.unit_number }}
                  </div>
                  <div class="text-[10px] text-slate-500 mt-0.5">{{ row.lease.unit?.property?.name }}</div>
                </div>
                <span v-else class="text-slate-400 italic">Tidak ada unit</span>
              </td>

              <!-- Periode Sewa -->
              <td class="p-4 align-top">
                <div v-if="row.lease" class="text-slate-600 space-y-0.5">
                  <div>Mulai: <span class="font-semibold">{{ formatIndonesianDate(row.lease.start_date) }}</span></div>
                  <div>Selesai: <span class="font-semibold text-rose-600">{{ formatIndonesianDate(row.lease.end_date) }}</span></div>
                </div>
                <span v-else class="text-slate-400">-</span>
              </td>

              <!-- Status Pembayaran / Kontrak -->
              <td class="p-4 align-top">
                <div v-if="row.lease" class="flex items-center gap-1.5 flex-wrap">
                  <!-- Badge jika Status Lease Complete -->
                  <span v-if="row.lease.status === 'COMPLETE' || row.lease.status === 'complete' || row.lease.status === 'completed'" class="inline-flex items-center gap-1 px-2.5 py-1 bg-blue-100 text-blue-700 border border-blue-300 rounded-full text-[10px] font-bold">
                    <CheckCheck class="w-3 h-3" /> Selesai (Complete)
                  </span>

                  <!-- Cek Status Invoice jika ada -->
                  <template v-if="row.lease.invoices && row.lease.invoices.length > 0">
                    <div v-for="inv in row.lease.invoices" :key="inv.id">
                      <span v-if="isInvoicePaid(inv)" class="inline-flex items-center gap-1 px-2.5 py-1 bg-emerald-100 text-emerald-700 border border-emerald-300 rounded-full text-[10px] font-bold">
                        <CheckCircle2 class="w-3 h-3" /> Sudah Dibayar (Rp {{ Number(inv.amount).toLocaleString('id-ID') }})
                      </span>
                      <span v-else-if="inv.status === 'EXPIRED'" class="inline-flex items-center gap-1 px-2.5 py-1 bg-amber-100 text-amber-700 border border-amber-300 rounded-full text-[10px] font-bold">
                        <AlertCircle class="w-3 h-3" /> Expired (Rp {{ Number(inv.amount).toLocaleString('id-ID') }})
                      </span>
                      <span v-else class="inline-flex items-center gap-1 px-2.5 py-1 bg-rose-100 text-rose-700 border border-rose-300 rounded-full text-[10px] font-bold">
                        <AlertCircle class="w-3 h-3" /> Belum Dibayar (Rp {{ Number(inv.amount).toLocaleString('id-ID') }})
                      </span>
                    </div>
                  </template>
                  <span v-else-if="!(row.lease.status === 'COMPLETE' || row.lease.status === 'complete' || row.lease.status === 'completed')" class="text-slate-400 text-[11px] italic">Belum ada tagihan</span>
                </div>
                <span v-else class="text-slate-400">-</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>
