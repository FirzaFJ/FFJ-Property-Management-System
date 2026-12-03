<script setup>
import { ref, computed, onMounted } from 'vue';
import api from '../../api/axios';
import Swal from 'sweetalert2';
import { showToast, showAlert, showConfirm } from '../../utils/swal';
import { FileText, Send, CheckCircle, Eye, X, Building2, User, Calendar, CreditCard, RotateCcw, CalendarClock, Search, LogOut } from 'lucide-vue-next';
import {
  addDaysToDateString,
  formatIndonesianDate,
  getCalendarDayDifference,
  getIndonesiaDateString,
} from '../../utils/date';

const invoices = ref([]);
const loading = ref(false);
const activeFilter = ref(['UNPAID', 'PAID']);
const selectedPropertyIds = ref(null);
const searchQuery = ref(''); // State untuk input pencarian
const invoiceStatuses = ['UNPAID', 'PAID', 'COMPLETE', 'EXPIRED'];

// State untuk Modal Detail Invoice
const showDetailModal = ref(false);
const selectedDetailInvoice = ref(null);

const fetchInvoices = async () => {
  loading.value = true;
  try {
    const { data } = await api.get('/invoices', {
      params: { statuses: invoiceStatuses }
    });
    invoices.value = data.data;
  } catch (error) {
    console.error('Gagal mengambil daftar tagihan:', error);
  } finally {
    loading.value = false;
  }
};

const propertyOptions = computed(() => {
  const properties = new Map();

  invoices.value.forEach((invoice) => {
    const property = invoice.lease?.unit?.property;
    if (property?.id != null) {
      properties.set(String(property.id), property.name || 'Properti tanpa nama');
    }
  });

  return Array.from(properties, ([id, name]) => ({ id, name }))
    .sort((first, second) => first.name.localeCompare(second.name, 'id'));
});

const isPropertySelected = (propertyId) => (
  selectedPropertyIds.value === null || selectedPropertyIds.value.includes(propertyId)
);

const togglePropertyFilter = (propertyId) => {
  const selectedIds = new Set(
    selectedPropertyIds.value === null
      ? propertyOptions.value.map((property) => property.id)
      : selectedPropertyIds.value
  );

  if (selectedIds.has(propertyId)) {
    selectedIds.delete(propertyId);
  } else {
    selectedIds.add(propertyId);
  }

  const nextSelectedIds = Array.from(selectedIds);
  selectedPropertyIds.value = nextSelectedIds.length === propertyOptions.value.length
    ? null
    : nextSelectedIds;
};

// Gabungkan filter status, properti, dan kata kunci pencarian secara lokal.
const filteredInvoices = computed(() => {
  const query = searchQuery.value.toLowerCase().trim();

  return invoices.value.filter((invoice) => {
    const propertyId = invoice.lease?.unit?.property?.id == null
      ? null
      : String(invoice.lease.unit.property.id);
    const tenantName = invoice.lease?.tenant?.name?.toLowerCase() || '';
    const unitNumber = invoice.lease?.unit?.unit_number?.toLowerCase() || '';
    const propertyName = invoice.lease?.unit?.property?.name?.toLowerCase() || '';
    const invoiceNumber = invoice.invoice_number?.toLowerCase() || '';

    return activeFilter.value.includes(invoice.status)
      && (
        selectedPropertyIds.value === null
        || (propertyId !== null && selectedPropertyIds.value.includes(propertyId))
      )
      && (
        !query
        || tenantName.includes(query)
        || unitNumber.includes(query)
        || propertyName.includes(query)
        || invoiceNumber.includes(query)
      );
  });
});

// Logika Toggle Multi-Select Filter
const toggleFilter = (status) => {
  const index = activeFilter.value.indexOf(status);
  if (index > -1) {
    if (activeFilter.value.length > 1) {
      activeFilter.value.splice(index, 1);
    }
  } else {
    activeFilter.value.push(status);
  }

};

const isFilterActive = (status) => {
  if (status === 'ALL') {
    return activeFilter.value.length === invoiceStatuses.length;
  }
  return activeFilter.value.includes(status);
};

// Buka Modal Detail
const openDetailModal = (inv) => {
  selectedDetailInvoice.value = inv;
  showDetailModal.value = true;
};

// Konfirmasi Pembayaran Manual oleh Landlord
const confirmManualPayment = async (invoiceId) => {
  const confirmed = await showConfirm(
    'Konfirmasi Pembayaran?',
    'Apakah Anda yakin pembayaran tunai sudah diterima? Pembayaran akan dicatat dan tagihan ditandai LUNAS.'
  );

  if (confirmed) {
    try {
      await api.put(`/invoices/${invoiceId}/pay`, { status: 'PAID' });
      showToast('success', 'Pembayaran tunai berhasil dicatat dan tagihan ditandai lunas.');
      fetchInvoices();
      if (showDetailModal.value) {
        showDetailModal.value = false;
      }
    } catch (error) {
      console.error('Gagal konfirmasi bayar:', error);
      showAlert('error', 'Gagal!', error.response?.data?.message || 'Terjadi kesalahan.');
    }
  }
};

// Batalkan Status Lunas (Rollback dari PAID ke UNPAID jika salah pencet)
const cancelPayment = async (invoiceId) => {
  const confirmed = await showConfirm(
    'Batalkan Status Lunas?',
    'Status tagihan ini akan dikembalikan menjadi BELUM DIBAYAR (UNPAID). Lanjutkan?'
  );

  if (confirmed) {
    try {
      await api.put(`/invoices/${invoiceId}/unpay`, { status: 'UNPAID' });
      showToast('success', 'Status tagihan dikembalikan menjadi BELUM DIBAYAR.');
      fetchInvoices();
      if (showDetailModal.value) {
        showDetailModal.value = false;
      }
    } catch (error) {
      console.error('Gagal membatalkan status bayar:', error);
      showAlert('error', 'Gagal!', error.response?.data?.message || 'Terjadi kesalahan.');
    }
  }
};

// Fungsi mengecek apakah masa sewa tinggal <= 7 hari lagi
const isLeaseExpiringSoon = (endDateStr) => {
  if (!endDateStr) return false;

  const diffDays = getCalendarDayDifference(getIndonesiaDateString(), endDateStr);

  return diffDays !== null && diffDays >= 0 && diffDays <= 7;
};

// Fungsi Kirim Notifikasi Perpanjangan / Pengakhiran Sewa via WhatsApp
const sendLeaseRenewalNotification = (inv) => {
  const tenantPhone = inv.lease?.tenant?.phone_number;

  if (!tenantPhone) {
    showAlert('Peringatan', 'Nomor WhatsApp penyewa tidak ditemukan.', 'warning');
    return;
  }

  let formattedPhone = tenantPhone.replace(/\D/g, '');
  if (formattedPhone.startsWith('0')) {
    formattedPhone = '62' + formattedPhone.slice(1);
  }

  const tenantName = inv.lease?.tenant?.name || 'Penyewa';
  const propertyName = inv.lease?.unit?.property?.name || '-';
  const unitNumber = inv.lease?.unit?.unit_number || '-';
  const endDateString = inv.lease?.end_date || '';
  const endDate = formatIndonesianDate(endDateString);
  const daysUntilEnd = getCalendarDayDifference(getIndonesiaDateString(), endDateString);
  const remainingDays = daysUntilEnd === null ? 0 : Math.max(0, daysUntilEnd);

  let message = `Halo Kak *${tenantName}*,\n\n`;
  message += `Mengingatkan kembali bahwa masa sewa unit Anda di *${propertyName}* (Unit ${unitNumber}) akan berakhir pada tanggal *${endDate}* (tinggal *${remainingDays} hari lagi*).\n\n`;
  message += `Mohon konfirmasinya apakah Kakak berencana untuk *MEMPERPANJANG SEWA* untuk periode berikutnya atau akan *MENGAKHIRI SEWA / CHECK-OUT*?\n\n`;
  message += `Terima kasih! 🙏`;

  const waUrl = `https://wa.me/${formattedPhone}?text=${encodeURIComponent(message)}`;
  window.open(waUrl, '_blank');
};

// Fungsi Kirim Jadwal Check-out & Inspeksi Fisik via WhatsApp
const sendCheckOutScheduleWhatsApp = (inv) => {
  const tenantPhone = inv.lease?.tenant?.phone_number;
  if (!tenantPhone) {
    showAlert('Peringatan', 'Nomor WhatsApp penyewa tidak ditemukan.', 'warning');
    return;
  }

  let formattedPhone = tenantPhone.replace(/\D/g, '');
  if (formattedPhone.startsWith('0')) formattedPhone = '62' + formattedPhone.slice(1);

  const tenantName = inv.lease?.tenant?.name || 'Penyewa';
  const propertyName = inv.lease?.unit?.property?.name || '-';
  const unitNumber = inv.lease?.unit?.unit_number || '-';
  const endDate = formatIndonesianDate(inv.lease?.end_date);

  let message = `Halo Kak *${tenantName}*,\n\n`;
  message += `Menindaklanjuti keputusan Anda untuk mengakhiri sewa di *${propertyName}* (Unit ${unitNumber}) pada tanggal *${endDate}*:\n\n`;
  message += `Kami ingin menjadwalkan proses *Inspeksi Kamar Fisik* dan pengembalian kunci/deposit pada hari tersebut. Mohon informasikan jam berapa Kakak siap untuk dicek bersama.\n\n`;
  message += `Pastikan utilitas dan fasilitas kamar dalam kondisi aman. Terima kasih! 🙏`;

  const waUrl = `https://wa.me/${formattedPhone}?text=${encodeURIComponent(message)}`;
  window.open(waUrl, '_blank');
};

// Fungsi Perpanjang Kontrak dengan Perhitungan Nominal Otomatis Berbasis Harga Unit Master
const renewLeaseInvoice = async (inv) => {
  const startDateStr = addDaysToDateString(inv.lease?.end_date, 1);
  const defaultEndDateStr = addDaysToDateString(inv.lease?.end_date, 30);
  if (!startDateStr || !defaultEndDateStr) {
    showAlert('error', 'Gagal!', 'Tanggal akhir masa sewa tidak valid.');
    return;
  }

  const unitPrice = inv.lease?.unit?.monthly_price ?? inv.unit?.monthly_price;
  const baseMonthlyAmount = Number(unitPrice ?? inv.amount ?? 0);

  const { value: formValues } = await Swal.fire({
    title: 'Perpanjang Masa Sewa',
    html: `
      <div style="text-align: left; font-size: 13px;">
        <p style="margin-bottom: 8px; color: #64748b;">
          Mulai Periode Baru: <b>${formatIndonesianDate(startDateStr)}</b>
        </p>

        <label style="font-weight: bold; color: #475569;">Pilih Tanggal Selesai Sewa Baru:</label>
        <input type="date" id="swal-end-date" class="swal2-input" value="${defaultEndDateStr}" style="margin: 5px 0 12px 0; width: 90%;">

        <div style="background-color: #f1f5f9; padding: 10px; border-radius: 8px; margin-bottom: 12px;">
          <span style="display: block; color: #64748b; font-size: 11px;">ESTIMASI SISA HARI</span>
          <span id="swal-days-count" style="font-weight: bold; font-size: 14px; color: #1e293b;">30 Hari</span>
        </div>

        <div style="background-color: #eff6ff; padding: 10px; border-radius: 8px; margin-bottom: 12px;">
          <span style="display: block; color: #1d4ed8; font-size: 11px;">TENGGAT BAYAR / BILLING DAY</span>
          <span id="swal-billing-date" style="font-weight: bold; font-size: 14px; color: #1e40af;">-</span>
        </div>

        <label style="font-weight: bold; color: #475569;">Nominal Tagihan Otomatis (Rp):</label>
        <input type="number" disabled id="swal-amount" class="swal2-input" value="${baseMonthlyAmount}" style="margin: 5px 0 0 0; width: 90%;">
      </div>
    `,
    focusConfirm: false,
    showCancelButton: true,
    confirmButtonText: 'Terbitkan Kontrak & Tagihan',
    cancelButtonText: 'Batal',
    confirmButtonColor: '#2563eb',
    didOpen: () => {
      const endDateInput = document.getElementById('swal-end-date');
      const amountInput = document.getElementById('swal-amount');
      const daysCountSpan = document.getElementById('swal-days-count');
      const billingDateSpan = document.getElementById('swal-billing-date');

      const calculateProratedAmount = () => {
        const periodDays = getCalendarDayDifference(startDateStr, endDateInput.value);

        if (periodDays === null || periodDays < 0) {
          daysCountSpan.innerText = 'Tanggal tidak valid';
          billingDateSpan.innerText = '-';
          amountInput.value = 0;
          return;
        }

        const diffDays = periodDays + 1;
        const billingDate = addDaysToDateString(startDateStr, Math.floor((diffDays - 1) / 2));

        daysCountSpan.innerText = `${diffDays} Hari`;
        billingDateSpan.innerText = formatIndonesianDate(billingDate);

        const dailyRate = baseMonthlyAmount / 30;
        amountInput.value = Math.round(dailyRate * diffDays);
      };

      calculateProratedAmount();
      endDateInput.addEventListener('change', calculateProratedAmount);
    },
    preConfirm: () => {
      return {
        new_end_date: document.getElementById('swal-end-date').value,
        amount: document.getElementById('swal-amount').value
      }
    }
  });

  if (formValues) {
    if (!formValues.new_end_date) {
      showAlert('Peringatan', 'Tanggal selesai sewa harus diisi!', 'warning');
      return;
    }

    try {
      loading.value = true;
      await api.post(`/invoices/${inv.id}/renew`, {
        new_end_date: formValues.new_end_date,
        amount: formValues.amount
      });
      showToast('success', 'Kontrak baru & tagihan periode berikutnya berhasil dibuat!');
      fetchInvoices();
      if (showDetailModal.value) showDetailModal.value = false;
    } catch (error) {
      console.error('Gagal memperpanjang sewa:', error);
      showAlert('error', 'Gagal!', error.response?.data?.message || 'Terjadi kesalahan.');
    } finally {
      loading.value = false;
    }
  }
};

const endLeaseAndVacateUnit = async (invoice) => {
  const confirmed = await showConfirm(
    'Akhiri Sewa & Kosongkan Unit?',
    'Pastikan penyewa sudah meninggalkan unit. Sewa akan diakhiri dan unit tersedia kembali. Invoice EXPIRED tetap disimpan sebagai riwayat tunggakan dan tidak dihitung sebagai pemasukan.'
  );

  if (!confirmed) return;

  try {
    loading.value = true;
    await api.post(`/invoices/${invoice.id}/checkout`, {
      checkout_date: getIndonesiaDateString(),
    });
    showToast('success', 'Sewa diakhiri. Unit tersedia kembali dan invoice expired tetap tersimpan.');
    await fetchInvoices();
    if (showDetailModal.value) showDetailModal.value = false;
  } catch (error) {
    console.error('Gagal mengakhiri sewa:', error);
    showAlert('error', 'Gagal!', error.response?.data?.message || 'Terjadi kesalahan saat mengakhiri sewa.');
  } finally {
    loading.value = false;
  }
};

// Fungsi Proses Check-out dengan Pilihan Tanggal Terbatas
const processCheckOut = async (inv) => {
  const endDateStr = inv.lease?.end_date || '';
  const todayStr = getIndonesiaDateString();

  const { value: checkoutDate } = await Swal.fire({
    title: 'Proses Check-out Penyewa',
    html: `
      <div style="text-align: left; font-size: 13px;">
        <p style="margin-bottom: 4px; color: #64748b;">
          Masa Kontrak Berakhir: <b>${formatIndonesianDate(endDateStr)}</b>
        </p>
        <p style="margin-bottom: 12px; color: #64748b; font-size: 11px;">
          Pilih tanggal aktual penyewa keluar dari unit:
        </p>

        <label style="font-weight: bold; color: #475569;">Tanggal Check-out:</label>
        <input type="date" id="swal-checkout-date" class="swal2-input"
               min="${todayStr}"
               max="${endDateStr}"
               value="${todayStr}"
               style="margin: 5px 0 0 0; width: 90%;">
      </div>
    `,
    focusConfirm: false,
    showCancelButton: true,
    confirmButtonText: 'Proses Check-out',
    cancelButtonText: 'Batal',
    confirmButtonColor: '#e11d48', // Warna merah (rose)
    preConfirm: () => {
      const selectedDate = document.getElementById('swal-checkout-date').value;
      if (!selectedDate) {
        Swal.showValidationMessage('Tanggal check-out harus diisi!');
        return false;
      }
      if (selectedDate < todayStr || selectedDate > endDateStr) {
        Swal.showValidationMessage('Tanggal check-out harus antara hari ini dan tanggal akhir masa sewa.');
        return false;
      }
      return selectedDate;
    }
  });

  if (checkoutDate) {
    try {
      loading.value = true;
      await api.post(`/invoices/${inv.id}/checkout`, {
        checkout_date: checkoutDate
      });
      showToast('success', 'Proses check-out berhasil dicatat. Unit kini kosong.');
      fetchInvoices();
      if (showDetailModal.value) showDetailModal.value = false;
    } catch (error) {
      console.error('Gagal memproses check-out:', error);
      showAlert('error', 'Gagal!', error.response?.data?.message || 'Terjadi kesalahan.');
    } finally {
      loading.value = false;
    }
  }
};

// Fungsi Kirim Tagihan via WhatsApp (Dilengkapi Payment URL Midtrans)
const sendWhatsAppNotification = async (inv) => {
  const tenantPhone = inv.lease?.tenant?.phone_number;

  if (!tenantPhone) {
    showAlert('Peringatan', 'Nomor WhatsApp penyewa tidak ditemukan.', 'warning');
    return;
  }

  let paymentUrl = inv.payment_url;

  if (!paymentUrl) {
    try {
      const { data } = await api.post(`/invoices/${inv.id}/snap-token`);
      paymentUrl = data.payment_url || data.redirect_url || (data.snap_token ? `https://app.sandbox.midtrans.com/snap/v2/vtweb/${data.snap_token}` : '');
    } catch (err) {
      console.error('Gagal mengambil link pembayaran:', err);
    }
  }

  let formattedPhone = tenantPhone.replace(/\D/g, '');
  if (formattedPhone.startsWith('0')) {
    formattedPhone = '62' + formattedPhone.slice(1);
  }

  const invoiceNumber = inv.invoice_number;
  const unitNumber = inv.lease?.unit?.unit_number || '-';
  const propertyName = inv.lease?.unit?.property?.name || '-';
  const totalAmount = Number(Number(inv.amount || 0) + Number(inv.penalty_amount || 0)).toLocaleString('id-ID');
  const dueDate = formatIndonesianDate(inv.due_date);

  let message = `Halo Kak *${inv.lease?.tenant?.name}*,\n\nBerikut adalah rincian tagihan sewa Anda di *${propertyName}* (Unit ${unitNumber}):\n\n*No. Invoice:* ${invoiceNumber}\n*Total Tagihan:* Rp ${totalAmount}\n*Jatuh Tempo:* ${dueDate}`;

  if (paymentUrl) {
    message += `\n\n*Link Pembayaran:*\n${paymentUrl}`;
  }

  message += `\n\nMohon segera melakukan pembayaran agar status sewa tetap aktif. Terima kasih!`;

  const waUrl = `https://wa.me/${formattedPhone}?text=${encodeURIComponent(message)}`;
  window.open(waUrl, '_blank');
};

const getStatusBadge = (status) => {
  switch (status) {
    case 'PAID':
      return 'bg-emerald-100 text-emerald-800 border-emerald-300';
    case 'UNPAID':
      return 'bg-rose-100 text-rose-800 border-rose-300';
    case 'EXPIRED':
      return 'bg-slate-100 text-slate-700 border-slate-300';
    case 'COMPLETE':
      return 'bg-blue-100 text-blue-800 border-blue-300';
    default:
      return 'bg-amber-100 text-amber-800 border-amber-300';
  }
};

const isInvoiceDueSoon = (invoice) => {
  if (invoice.status !== 'UNPAID' || !invoice.due_date) return false;

  const daysUntilDue = getCalendarDayDifference(getIndonesiaDateString(), invoice.due_date);

  return daysUntilDue !== null && daysUntilDue >= 0 && daysUntilDue < 7;
};

// Fungsi untuk menghitung sisa tenggat masa sewa dalam Bulan & Hari
const getLeaseRemainingTime = (endDateStr) => {
  if (!endDateStr) return null;

  const totalDays = getCalendarDayDifference(getIndonesiaDateString(), endDateStr);
  if (totalDays === null) return null;

  if (totalDays < 0) {
    return { isExpired: true, text: `Lewat ${Math.abs(totalDays)} Hari` };
  }

  if (totalDays === 0) {
    return { isExpired: false, text: 'Berakhir Hari Ini' };
  }

  const months = Math.floor(totalDays / 30);
  const remainingDays = totalDays % 30;

  let timeText = '';
  if (months > 0) {
    timeText += `${months} Bulan `;
  }
  if (remainingDays > 0) {
    timeText += `${remainingDays} Hari`;
  }

  return {
    isExpired: false,
    totalDays,
    text: timeText.trim()
  };
};

onMounted(() => {
  fetchInvoices();
});
</script>

<template>
  <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
    <div>
      <h3 class="text-lg font-bold text-slate-800">Daftar Tagihan & Pembayaran</h3>
      <p class="text-xs text-slate-500">Kelola invoice bulanan, lihat detail, dan cetak kwitansi pembayaran.</p>
    </div>

    <!-- Search and filters -->
    <div class="flex flex-col items-stretch gap-3 w-full sm:w-auto">
      <!-- Input Pencarian -->
      <div class="relative">
        <span class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none text-slate-400">
          <Search class="w-4 h-4" />
        </span>
        <input
          v-model="searchQuery"
          type="text"
          placeholder="Cari penyewa, unit, properti..."
          class="w-full sm:w-64 pl-9 pr-4 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:bg-white transition"
        />
      </div>

      <div class="flex flex-col sm:flex-row sm:items-center gap-3">
        <!-- Multi-select property filter -->
        <details class="relative">
          <summary class="list-none cursor-pointer px-3 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-200 rounded-lg hover:bg-slate-50">
            Properti
            <span class="ml-1 text-slate-500">
              {{ selectedPropertyIds === null ? 'Semua' : `${selectedPropertyIds.length} dipilih` }}
            </span>
          </summary>
          <div class="absolute right-0 z-30 mt-2 w-64 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white p-3 shadow-lg">
            <div class="flex items-center justify-between gap-2 pb-2 border-b border-slate-100">
              <span class="text-xs font-semibold text-slate-700">Filter Properti</span>
              <button
                v-if="selectedPropertyIds !== null"
                type="button"
                @click="selectedPropertyIds = null"
                class="text-xs font-semibold text-blue-600 hover:text-blue-700"
              >
                Reset
              </button>
            </div>
            <p v-if="propertyOptions.length === 0" class="py-3 text-xs text-slate-400">
              Belum ada properti pada daftar tagihan.
            </p>
            <label
              v-for="property in propertyOptions"
              :key="property.id"
              class="flex cursor-pointer items-center gap-2 rounded-lg px-2 py-2 text-xs text-slate-700 hover:bg-slate-50"
            >
              <input
                type="checkbox"
                :checked="isPropertySelected(property.id)"
                @change="togglePropertyFilter(property.id)"
                class="rounded border-slate-300 text-blue-600 focus:ring-blue-500"
              />
              <span class="truncate">{{ property.name }}</span>
            </label>
          </div>
        </details>

        <!-- Status multi-select -->
        <div class="flex flex-wrap gap-2">
          <button
            v-for="status in invoiceStatuses"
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
  </div>

  <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 mt-8">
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
          <tr v-else-if="filteredInvoices.length === 0">
            <td colspan="7" class="p-6 text-center text-slate-400">Tidak ada tagihan ditemukan.</td>
          </tr>
          <tr
            v-for="inv in filteredInvoices"
            :key="inv.id"
            :class="[
              'transition',
              (!inv.lease?.checkout_date && isInvoiceDueSoon(inv))
                ? 'bg-rose-50 hover:bg-rose-100/70 border-l-4 border-rose-500'
                : (!inv.lease?.checkout_date && inv.status === 'PAID' && isLeaseExpiringSoon(inv.lease?.end_date))
                ? 'bg-amber-50 hover:bg-amber-100/70 border-l-4 border-amber-500'
                : 'hover:bg-slate-50/80'
            ]"
          >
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
              <div class="flex items-center justify-start gap-1.5 flex-wrap">
                <!-- Tombol Lihat Detail Invoice -->
                <button
                  @click="openDetailModal(inv)"
                  class="p-1.5 bg-slate-100 text-slate-700 text-xs rounded-lg hover:bg-slate-200 transition shadow-sm border border-slate-200"
                  title="Lihat Detail"
                >
                  <Eye class="w-3.5 h-3.5" />
                </button>

                <!-- Tombol Kwitansi (Khusus PAID) -->
                <router-link
                  v-if="inv.status === 'PAID'"
                  :to="`/invoices/${inv.id}/receipt`"
                  class="px-3 py-1.5 bg-blue-600 text-white text-xs font-semibold rounded-lg hover:bg-blue-700 transition shadow-sm flex items-center gap-1"
                  title="Cetak / Lihat Kwitansi"
                >
                  <FileText class="w-3.5 h-3.5" /> Kwitansi
                </router-link>

                <!-- Tombol Batalkan Lunas (Khusus PAID jika salah pencet) -->
                <button
                  v-if="inv.status === 'PAID'"
                  @click="cancelPayment(inv.id)"
                  class="p-1.5 bg-amber-500 text-white text-xs rounded-lg hover:bg-amber-600 transition shadow-sm flex items-center gap-1"
                  title="Batalkan Status Lunas (Kembalikan ke UNPAID)"
                >
                  <RotateCcw class="w-3.5 h-3.5" /> Batalkan Lunas
                </button>

                <!-- Tombol Bayar / Tandai Lunas (Khusus UNPAID) -->
                <button
                  v-if="inv.status === 'UNPAID' || inv.status === 'EXPIRED'"
                  @click="confirmManualPayment(inv.id)"
                  class="px-3 py-1.5 bg-emerald-600 text-white text-xs font-semibold rounded-lg hover:bg-emerald-700 transition shadow-sm flex items-center gap-1"
                  title="Tandai Sudah Lunas"
                >
                  <CheckCircle class="w-3.5 h-3.5" /> Bayar
                </button>

                <button
                  v-if="inv.status === 'EXPIRED' && inv.lease?.status === 'active'"
                  @click="endLeaseAndVacateUnit(inv)"
                  class="px-3 py-1.5 bg-rose-600 text-white text-xs font-semibold rounded-lg hover:bg-rose-700 transition shadow-sm flex items-center gap-1"
                  title="Akhiri sewa dan kosongkan unit"
                >
                  <LogOut class="w-3.5 h-3.5" /> Akhiri Sewa
                </button>

                <!-- Tombol Kirim WhatsApp (Khusus UNPAID) -->
                <button
                  v-if="inv.status === 'UNPAID'"
                  @click="sendWhatsAppNotification(inv)"
                  class="p-1.5 bg-emerald-600 text-white text-xs rounded-lg hover:bg-emerald-700 transition shadow-sm flex items-center gap-1"
                  title="Kirim Tagihan via WhatsApp"
                >
                  <Send class="w-3.5 h-3.5" /> Kirim Tagihan
                </button>

              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- MODAL DETAIL INVOICE -->
    <div v-if="showDetailModal" class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4 z-50">
        <div class="bg-white rounded-2xl p-6 w-full max-w-lg shadow-xl space-y-5 max-h-[90vh] overflow-y-auto">
            <div class="flex justify-between items-center border-b pb-3">
            <h4 class="font-bold text-base text-slate-800 flex items-center gap-2">
                <FileText class="w-5 h-5 text-blue-600" /> Detail Tagihan #{{ selectedDetailInvoice?.invoice_number }}
            </h4>
            <button @click="showDetailModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                <X class="w-5 h-5" />
            </button>
            </div>

            <div v-if="selectedDetailInvoice" class="space-y-4 text-xs text-slate-600">
            <!-- Banner Peringatan: Hanya muncul jika PAID, segera berakhir, DAN BELUM ada jadwal checkout -->
            <div v-if="selectedDetailInvoice.status === 'PAID' && isLeaseExpiringSoon(selectedDetailInvoice.lease?.end_date) && !selectedDetailInvoice.lease?.checkout_date" class="bg-indigo-50 border border-indigo-200 p-3 rounded-xl space-y-2">
                <div class="flex items-center justify-between">
                <div>
                    <span class="font-bold text-indigo-900 block text-xs">Masa Sewa Segera Berakhir!</span>
                    <span class="text-[11px] text-indigo-700">Berakhir pada {{ formatIndonesianDate(selectedDetailInvoice.lease?.end_date) }}.</span>
                </div>
                <button
                    @click="sendLeaseRenewalNotification(selectedDetailInvoice)"
                    class="px-3 py-1.5 bg-indigo-600 text-white text-xs font-bold rounded-lg hover:bg-indigo-700 transition shadow-sm flex items-center gap-1 cursor-pointer"
                >
                    <CalendarClock class="w-3.5 h-3.5" /> Tanya Perpanjangan
                </button>
                </div>
                <!-- Tombol Opsi Lanjutan (Renewal & Check-out) -->
                <div class="pt-2 border-t border-indigo-100 flex gap-1.5 flex-wrap">
                <button
                    @click="sendCheckOutScheduleWhatsApp(selectedDetailInvoice)"
                    class="flex-1 py-1.5 px-2 bg-slate-700 text-white text-[11px] font-semibold rounded-lg hover:bg-slate-800 transition text-center"
                >
                    💬 WA Jadwal Check-out
                </button>
                <button
                    @click="renewLeaseInvoice(selectedDetailInvoice)"
                    class="flex-1 py-1.5 px-2 bg-indigo-600 text-white text-[11px] font-semibold rounded-lg hover:bg-indigo-700 transition text-center"
                >
                    🔄 Buat Tagihan Baru
                </button>
                <button
                    @click="processCheckOut(selectedDetailInvoice)"
                    class="py-1.5 px-2 bg-rose-600 text-white text-[11px] font-semibold rounded-lg hover:bg-rose-700 transition text-center"
                >
                    🚪 Check-out Unit
                </button>
                </div>
            </div>

            <!-- Status & Tanggal -->
            <div class="flex justify-between items-center bg-slate-50 p-3 rounded-xl border border-slate-100">
                <div>
                <span class="text-slate-400 block text-[10px]">STATUS INVOICE</span>
                <span :class="['mt-1 inline-block px-2.5 py-0.5 rounded-full text-[10px] font-bold border', getStatusBadge(selectedDetailInvoice.status)]">
                    {{ selectedDetailInvoice.status }}
                </span>
                </div>
                <div class="text-right">
                <span class="text-slate-400 block text-[10px]">JATUH TEMPO</span>
                <span class="font-bold text-rose-600 mt-1 block">{{ formatIndonesianDate(selectedDetailInvoice.due_date) }}</span>
                </div>
            </div>

            <div
              v-if="selectedDetailInvoice.status === 'EXPIRED' && selectedDetailInvoice.lease?.status === 'active'"
              class="flex items-center justify-between gap-3 bg-amber-50 border border-amber-200 p-3 rounded-xl"
            >
              <span class="text-[11px] text-amber-800">
                Tagihan telah jatuh tempo. Akhiri sewa dan kosongkan unit jika penyewa telah meninggalkan kamar. Invoice tetap disimpan sebagai riwayat tunggakan.
              </span>
              <button
                @click="endLeaseAndVacateUnit(selectedDetailInvoice)"
                class="shrink-0 px-3 py-1.5 bg-rose-600 text-white text-[11px] font-semibold rounded-lg hover:bg-rose-700 transition"
              >
                Akhiri Sewa
              </button>
            </div>

            <!-- Informasi Properti & Unit -->
            <div class="space-y-1.5">
                <span class="font-bold text-slate-400 uppercase text-[10px] tracking-wider">Informasi Unit & Properti</span>
                <div class="bg-blue-50/50 p-3 rounded-xl border border-blue-100 space-y-1">
                <div class="font-bold text-slate-800 flex items-center gap-1.5">
                    <Building2 class="w-4 h-4 text-blue-600" /> {{ selectedDetailInvoice.lease?.unit?.property?.name || '-' }}
                </div>
                <div class="text-slate-600">Unit Kamar: <span class="font-semibold">No. {{ selectedDetailInvoice.lease?.unit?.unit_number }}</span></div>
                <div class="text-slate-500 text-[11px]">{{ selectedDetailInvoice.lease?.unit?.property?.address }}</div>
                </div>
            </div>

            <!-- Informasi Penyewa -->
            <div class="space-y-1.5">
                <span class="font-bold text-slate-400 uppercase text-[10px] tracking-wider">Informasi Penyewa</span>
                <div class="bg-emerald-50/50 p-3 rounded-xl border border-emerald-100 space-y-1">
                <div class="font-bold text-slate-800 flex items-center gap-1.5">
                    <User class="w-4 h-4 text-emerald-600" /> {{ selectedDetailInvoice.lease?.tenant?.name || '-' }}
                </div>
                <div class="text-slate-600">Email: {{ selectedDetailInvoice.lease?.tenant?.email || '-' }}</div>
                <div class="text-slate-600">No. HP / WhatsApp: {{ selectedDetailInvoice.lease?.tenant?.phone_number || '-' }}</div>
                </div>
            </div>

            <!-- Periode Sewa & Tenggat Sisa Waktu -->
            <div class="space-y-1.5">
                <span class="font-bold text-slate-400 uppercase text-[10px] tracking-wider">Periode Kontrak Sewa</span>
                <div class="bg-slate-50 p-3 rounded-xl border border-slate-100 space-y-2">
                <div class="flex justify-between">
                    <div>
                    <span class="text-slate-400 text-[10px] block">MULAI SEWA</span>
                    <span class="font-semibold text-slate-700">{{ formatIndonesianDate(selectedDetailInvoice.lease?.start_date) }}</span>
                    </div>
                    <div class="text-right">
                    <span class="text-slate-400 text-[10px] block">SELESAI SEWA</span>
                    <span class="font-semibold text-rose-600">{{ formatIndonesianDate(selectedDetailInvoice.lease?.end_date) }}</span>
                    </div>
                </div>

                <!-- Informasi Jadwal Check-out (Hanya muncul jika data checkout_date ada) -->
                <div v-if="selectedDetailInvoice.lease?.checkout_date" class="pt-2 border-t border-slate-200/60 flex justify-between items-center">
                    <span class="text-slate-500 text-[11px]">Jadwal Check-out:</span>
                    <span class="font-bold text-amber-600 text-[11px] bg-amber-50 px-2 py-0.5 rounded-md border border-amber-200 inline-flex items-center gap-1">
                        <LogOut class="w-3 h-3" /> {{ formatIndonesianDate(selectedDetailInvoice.lease?.checkout_date) }}
                    </span>
                </div>

                <!-- Indikator Tenggat Sisa Sewa -->
                <div v-if="selectedDetailInvoice.status !== 'COMPLETE' && selectedDetailInvoice.lease?.end_date" class="pt-2 border-t border-slate-200/60 flex items-center justify-between">
                    <span class="text-slate-500 text-[11px]">Sisa Tenggat Sewa:</span>
                    <span
                    :class="[
                        'font-bold px-2 py-0.5 rounded-md text-[11px]',
                        getLeaseRemainingTime(selectedDetailInvoice.lease?.end_date)?.isExpired
                        ? 'bg-rose-100 text-rose-700 border border-rose-200'
                        : 'bg-blue-100 text-blue-800 border border-blue-200'
                    ]"
                    >
                    {{ getLeaseRemainingTime(selectedDetailInvoice.lease?.end_date)?.text }}
                    </span>
                </div>
                </div>
            </div>

            <!-- Rincian Biaya -->
            <div class="space-y-2 pt-2 border-t border-slate-200">
                <span class="font-bold text-slate-400 uppercase text-[10px] tracking-wider">Rincian Nominal</span>
                <div class="space-y-1 text-slate-700">
                <div class="flex justify-between">
                    <span>Biaya Sewa Unit:</span>
                    <span class="font-semibold">Rp {{ Number(selectedDetailInvoice.amount || 0).toLocaleString('id-ID') }}</span>
                </div>
                <div v-if="selectedDetailInvoice.penalty_amount > 0" class="flex justify-between text-rose-600">
                    <span>Denda Keterlambatan:</span>
                    <span class="font-semibold">Rp {{ Number(selectedDetailInvoice.penalty_amount).toLocaleString('id-ID') }}</span>
                </div>
                <div class="flex justify-between pt-2 border-t border-slate-200 text-sm font-black text-slate-900">
                    <span>Total Tagihan:</span>
                    <span class="text-blue-600">Rp {{ Number(Number(selectedDetailInvoice.amount || 0) + Number(selectedDetailInvoice.penalty_amount || 0)).toLocaleString('id-ID') }}</span>
                </div>
                </div>
            </div>

            <!-- Tombol Aksi di Dalam Modal -->
            <div class="pt-4 flex gap-2 flex-wrap">
                <button
                type="button"
                @click="showDetailModal = false"
                class="flex-1 py-2 text-xs font-semibold text-slate-600 border border-slate-300 rounded-xl hover:bg-slate-50 transition cursor-pointer"
                >
                Tutup
                </button>

                <!-- Jika PAID -->
                <template v-if="selectedDetailInvoice.status === 'PAID'">
                <router-link
                    :to="`/invoices/${selectedDetailInvoice.id}/receipt`"
                    class="flex-1 py-2 text-xs font-bold bg-blue-600 text-white rounded-xl hover:bg-blue-700 transition flex items-center justify-center gap-1 shadow-sm text-center"
                >
                    <FileText class="w-4 h-4" /> Buka Kwitansi
                </router-link>

                <button
                    @click="cancelPayment(selectedDetailInvoice.id)"
                    class="py-2 px-3 text-xs font-bold bg-amber-500 text-white rounded-xl hover:bg-amber-600 transition flex items-center justify-center gap-1 shadow-sm cursor-pointer"
                    title="Batalkan Status Lunas"
                >
                    <RotateCcw class="w-4 h-4" /> Batalkan Lunas
                </button>
                </template>

                <!-- Jika UNPAID -->
                <button
                v-if="selectedDetailInvoice.status === 'UNPAID' || selectedDetailInvoice.status === 'EXPIRED'"
                @click="confirmManualPayment(selectedDetailInvoice.id)"
                class="flex-1 py-2 text-xs font-bold bg-emerald-600 text-white rounded-xl hover:bg-emerald-700 transition flex items-center justify-center gap-1 shadow-sm cursor-pointer"
                >
                <CheckCircle class="w-4 h-4" /> Tandai Lunas
                </button>
            </div>
            </div>
        </div>
    </div>
  </div>
</template>
