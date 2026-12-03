<script setup>
import { ref, computed, onMounted } from 'vue';
import api from '../../api/axios';
import { showToast, showConfirm, showAlert } from '../../utils/swal';
import { Plus, Pencil, Trash2, Building2, DoorOpen, UserPlus, FileText } from 'lucide-vue-next';
import {
  addDaysToDateString,
  formatIndonesianDate,
  getCalendarDayDifference,
  getIndonesiaDateString,
} from '../../utils/date';

const properties = ref([]);
const selectedProperty = ref(null);
const units = ref([]);
const existingTenants = ref([]);

// Modals State
const showPropertyModal = ref(false);
const showUnitModal = ref(false);
const showLeaseModal = ref(false);
const isEditProperty = ref(false);
const isEditUnit = ref(false);

// Forms
const propertyForm = ref({ id: null, name: '', address: '', type: 'kost' });
const unitForm = ref({ id: null, unit_number: '', type: 'Standard', monthly_price: 1000000, status: 'available' });

// Form Kontrak Sewa & Penyewa (Tanpa deposit_amount)
const selectedUnitForLease = ref(null);
const tenantMode = ref('new');
const selectedTenantId = ref('');
const leaseForm = ref({
  name: '',
  email: '',
  phone_number: '',
  identity_card_number: '',
  emergency_contact: '',
  start_date: getIndonesiaDateString(),
  end_date: '',
});

// Kalkulasi Durasi & Total Tagihan secara Real-time
const leaseCalculation = computed(() => {
  if (!leaseForm.value.start_date || !leaseForm.value.end_date || !selectedUnitForLease.value) {
    return { months: 0, days: 0, total: 0 };
  }

  const totalDays = getCalendarDayDifference(leaseForm.value.start_date, leaseForm.value.end_date);

  if (totalDays === null || totalDays <= 0) return { months: 0, days: 0, total: 0 };

  const months = Math.floor(totalDays / 30);
  const days = totalDays % 30;

  const monthlyPrice = selectedUnitForLease.value.monthly_price;
  const dailyPrice = monthlyPrice / 30;

  const total = (months * monthlyPrice) + (days * dailyPrice);

  return {
    months,
    days,
    total: Math.round(total)
  };
});

const billingDatePreview = computed(() => {
  if (!leaseForm.value.start_date || !leaseForm.value.end_date) return '';

  const durationDays = getCalendarDayDifference(leaseForm.value.start_date, leaseForm.value.end_date);
  if (durationDays === null || durationDays < 0) return '';

  const billingDate = addDaysToDateString(leaseForm.value.start_date, Math.floor(durationDays / 2));

  return formatIndonesianDate(billingDate);
});

// Fetch Properties
const fetchProperties = async () => {
  try {
    const { data } = await api.get('/properties');
    properties.value = data.data || [];
    if (properties.value.length > 0 && !selectedProperty.value) {
      selectProperty(properties.value[0]);
    }
  } catch (err) {
    console.error('Gagal mengambil data properti:', err);
  }
};

// Fetch Existing Tenants (Role Tenant)
const fetchTenants = async () => {
  try {
    const { data } = await api.get('/tenants');
    existingTenants.value = data.data || [];
  } catch (err) {
    console.error('Gagal mengambil daftar penyewa:', err);
  }
};

const getActiveLease = (tenant) => tenant.leases?.find((lease) => lease.status === 'active') || null;

// Select Property & Fetch Units
const selectProperty = async (prop) => {
  selectedProperty.value = prop;
  try {
    const { data } = await api.get(`/properties/${prop.id}/units`);
    units.value = data.data || [];
  } catch (err) {
    console.error('Gagal mengambil unit:', err);
  }
};

// Buka Modal Properti
const openPropertyModal = (prop = null) => {
  if (prop) {
    isEditProperty.value = true;
    propertyForm.value = { ...prop };
  } else {
    isEditProperty.value = false;
    propertyForm.value = { id: null, name: '', address: '', type: 'kost' };
  }
  showPropertyModal.value = true;
};

// Buka Modal Unit
const openUnitModal = (unit = null) => {
  if (unit) {
    isEditUnit.value = true;
    unitForm.value = { ...unit };
  } else {
    isEditUnit.value = false;
    unitForm.value = { id: null, unit_number: '', type: 'Standard', monthly_price: 1000000, status: 'available' };
  }
  showUnitModal.value = true;
};

// Buka Modal Sewakan Unit
const openLeaseModal = (unit) => {
  selectedUnitForLease.value = unit;
  tenantMode.value = 'new';
  selectedTenantId.value = '';
  leaseForm.value = {
    name: '',
    email: '',
    phone_number: '',
    identity_card_number: '',
    emergency_contact: '',
    start_date: getIndonesiaDateString(),
    end_date: '',
  };
  fetchTenants();
  showLeaseModal.value = true;
};

// Handler jika memilih Tenant yang sudah ada dari dropdown
const handleSelectExistingTenant = (event) => {
  const tenantId = event.target.value;
  if (!tenantId) return;
  const found = existingTenants.value.find(t => t.id == tenantId);
  if (found) {
    leaseForm.value.name = found.name;
    leaseForm.value.email = found.email;
    leaseForm.value.phone_number = found.phone_number || '';
    leaseForm.value.identity_card_number = found.identity_card_number || '';
    leaseForm.value.emergency_contact = found.emergency_contact || '';
  }
};

// Simpan Kontrak Sewa
const saveLease = async () => {
  try {
    const payload = {
      unit_id: selectedUnitForLease.value.id,
      ...leaseForm.value
    };

    await api.post('/leases', payload);
    showToast('success', `Unit ${selectedUnitForLease.value.unit_number} berhasil disewakan! Password default akun tenant: 123`);
    showLeaseModal.value = false;
    selectProperty(selectedProperty.value);
  } catch (err) {
    const validationMessage = Object.values(err.response?.data?.errors || {}).flat()[0];
    showAlert(
      'error',
      'Gagal!',
      validationMessage || err.response?.data?.message || 'Terjadi kesalahan saat menyewakan unit.'
    );
  }
};

// Simpan Properti
const saveProperty = async () => {
  try {
    if (isEditProperty.value) {
      await api.put(`/properties/${propertyForm.value.id}`, propertyForm.value);
      showToast('success', 'Properti berhasil diperbarui!');
    } else {
      await api.post('/properties', propertyForm.value);
      showToast('success', 'Properti baru berhasil ditambahkan!');
    }
    showPropertyModal.value = false;
    fetchProperties();
  } catch (err) {
    showAlert('error', 'Gagal!', 'Terjadi kesalahan saat menyimpan data properti.');
  }
};

// Hapus Properti
const deleteProperty = async (id) => {
  const confirmed = await showConfirm('Hapus Properti?', 'Tindakan ini akan menghapus data properti beserta seluruh unit di dalamnya!');
  if (confirmed) {
    try {
      await api.delete(`/properties/${id}`);
      showToast('success', 'Properti berhasil dihapus.');
      selectedProperty.value = null;
      fetchProperties();
    } catch (err) {
      showAlert('error', 'Gagal!', 'Tidak dapat menghapus properti.');
    }
  }
};

// Simpan Unit
const saveUnit = async () => {
  if (!selectedProperty.value) return;
  try {
    if (isEditUnit.value) {
      await api.put(`/properties/${selectedProperty.value.id}/units/${unitForm.value.id}`, unitForm.value);
      showToast('success', 'Unit kamar berhasil diperbarui!');
    } else {
      await api.post(`/properties/${selectedProperty.value.id}/units`, unitForm.value);
      showToast('success', 'Unit kamar baru berhasil ditambahkan!');
    }
    showUnitModal.value = false;
    selectProperty(selectedProperty.value);
  } catch (err) {
    showAlert('error', 'Gagal!', 'Terjadi kesalahan saat menyimpan data unit kamar.');
  }
};

// Hapus Unit
const deleteUnit = async (unitId) => {
  const confirmed = await showConfirm('Hapus Unit Kamar?', 'Tindakan ini akan menghapus data unit kamar secara permanen.');
  if (confirmed) {
    try {
      await api.delete(`/properties/${selectedProperty.value.id}/units/${unitId}`);
      showToast('success', 'Unit kamar berhasil dihapus.');
      selectProperty(selectedProperty.value);
    } catch (err) {
      showAlert('error', 'Gagal!', 'Tidak dapat menghapus unit kamar.');
    }
  }
};

onMounted(() => {
  fetchProperties();
});

// Fungsi Batalkan Sewa
const cancelLease = async (unit) => {
  const confirmed = await showConfirm(
    'Batalkan Sewa?',
    `Apakah Anda yakin ingin membatalkan sewa untuk Unit ${unit.unit_number}? Status unit akan kembali menjadi tersedia.`
  );

  if (confirmed) {
    try {
      await api.post(`/units/${unit.id}/terminate-lease`);
      showToast('success', 'Sewa berhasil dibatalkan, unit kini tersedia.');
      selectProperty(selectedProperty.value); // Refresh daftar unit
    } catch (err) {
      showAlert('error', 'Gagal!', err.response?.data?.message || 'Terjadi kesalahan saat membatalkan sewa.');
    }
  }
};
</script>

<template>
  <div class="space-y-8">
    <!-- Section Properti -->
    <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-sm">
      <div class="flex justify-between items-center mb-6">
        <div>
          <h2 class="text-xl font-bold text-slate-800 flex items-center gap-2">
            <Building2 class="w-5 h-5 text-blue-600" /> Daftar Properti
          </h2>
          <p class="text-xs text-slate-500">Kelola lokasi kost, apartemen, atau kontrakan Anda.</p>
        </div>
        <button @click="openPropertyModal()" class="flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-xs font-bold rounded-xl hover:bg-blue-700 transition shadow-sm cursor-pointer">
          <Plus class="w-4 h-4" /> Tambah Properti
        </button>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div
          v-for="prop in properties"
          :key="prop.id"
          @click="selectProperty(prop)"
          :class="[
            'p-5 rounded-xl border cursor-pointer transition flex flex-col justify-between shadow-sm',
            selectedProperty?.id === prop.id ? 'border-blue-600 bg-blue-50/50 ring-2 ring-blue-600/20' : 'border-slate-200 hover:border-slate-300 bg-white'
          ]"
        >
          <div>
            <div class="flex justify-between items-start">
              <span class="text-xs font-bold uppercase tracking-wider text-blue-600 bg-blue-100 px-2.5 py-0.5 rounded-md">{{ prop.type }}</span>
              <div class="flex gap-1">
                <button @click.stop="openPropertyModal(prop)" class="p-1.5 text-slate-400 hover:text-blue-600 hover:bg-blue-50 rounded-lg transition cursor-pointer" title="Edit Properti">
                  <Pencil class="w-4 h-4" />
                </button>
                <button @click.stop="deleteProperty(prop.id)" class="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition cursor-pointer" title="Hapus Properti">
                  <Trash2 class="w-4 h-4" />
                </button>
              </div>
            </div>
            <h3 class="font-bold text-slate-800 mt-3 text-lg">{{ prop.name }}</h3>
            <p class="text-xs text-slate-500 line-clamp-2 mt-1">{{ prop.address }}</p>
          </div>
          <div class="mt-4 pt-3 border-t border-slate-100 flex justify-between items-center text-xs text-slate-600">
            <span>Jumlah Unit:</span>
            <span class="font-bold bg-slate-100 px-2.5 py-1 rounded-lg text-slate-700">{{ prop.units?.length || 0 }} Unit</span>
          </div>
        </div>
      </div>
    </div>

    <!-- Section Unit Kamar -->
    <div v-if="selectedProperty" class="bg-white rounded-2xl p-6 border border-slate-200 shadow-sm">
      <div class="flex justify-between items-center mb-6">
        <div>
          <h2 class="text-xl font-bold text-slate-800 flex items-center gap-2">
            <DoorOpen class="w-5 h-5 text-emerald-600" /> Unit Kamar - {{ selectedProperty.name }}
          </h2>
          <p class="text-xs text-slate-500">Kelola daftar kamar dan status ketersediaan.</p>
        </div>
        <button @click="openUnitModal()" class="flex items-center gap-2 px-4 py-2 bg-emerald-600 text-white text-xs font-bold rounded-xl hover:bg-emerald-700 transition shadow-sm cursor-pointer">
          <Plus class="w-4 h-4" /> Tambah Unit
        </button>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4">
        <div v-for="unit in units" :key="unit.id" class="p-4 rounded-xl border border-slate-200 bg-white shadow-sm flex flex-col justify-between">
          <div>
            <div class="flex justify-between items-center">
              <span class="font-bold text-base text-slate-800">Unit {{ unit.unit_number }}</span>
              <span
                :class="[
                  'px-2.5 py-0.5 text-[10px] font-bold rounded-full border',
                  unit.status === 'available' ? 'bg-emerald-100 text-emerald-700 border-emerald-300' :
                  unit.status === 'occupied' ? 'bg-blue-100 text-blue-700 border-blue-300' :
                  'bg-amber-100 text-amber-700 border-amber-300'
                ]"
              >
                {{ unit.status }}
              </span>
            </div>
            <p class="text-xs text-slate-500 mt-1">Tipe: {{ unit.type }}</p>
            <p class="text-sm font-extrabold text-slate-800 mt-3">
              Rp {{ Number(unit.monthly_price).toLocaleString('id-ID') }} <span class="text-[10px] font-normal text-slate-400">/bln</span>
            </p>
          </div>

          <div class="mt-4 pt-3 border-t border-slate-100 flex flex-col gap-2">
            <!-- Tombol Sewakan Unit (Jika Available) -->
            <button
              v-if="unit.status === 'available'"
              @click="openLeaseModal(unit)"
              class="w-full flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-bold bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition shadow-sm cursor-pointer"
            >
              <UserPlus class="w-3.5 h-3.5" /> Sewakan Unit
            </button>

            <!-- Tombol Batalkan Sewa (Jika Occupied / Terisi) -->
            <button
              v-if="unit.status === 'occupied'"
              @click="cancelLease(unit)"
              class="w-full flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-bold bg-amber-500 text-white rounded-lg hover:bg-amber-600 transition shadow-sm cursor-pointer"
            >
              ⚠️ Batalkan Sewa
            </button>

            <div class="flex justify-end gap-1.5">
              <button @click="openUnitModal(unit)" class="flex items-center gap-1 px-3 py-1.5 text-xs font-semibold bg-slate-50 border border-slate-200 text-slate-600 rounded-lg hover:bg-slate-100 transition cursor-pointer">
                <Pencil class="w-3.5 h-3.5" /> Edit
              </button>
              <button @click="deleteUnit(unit.id)" class="flex items-center gap-1 px-3 py-1.5 text-xs font-semibold bg-rose-50 text-rose-600 rounded-lg hover:bg-rose-100 transition cursor-pointer">
                <Trash2 class="w-3.5 h-3.5" /> Hapus
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- MODAL PROPERTI (TAMBAH / EDIT) -->
    <div v-if="showPropertyModal" class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4 z-50">
      <div class="bg-white rounded-2xl p-6 w-full max-w-md shadow-xl">
        <h3 class="font-bold text-lg text-slate-800 mb-4">{{ isEditProperty ? 'Edit Properti' : 'Tambah Properti' }}</h3>
        <form @submit.prevent="saveProperty" class="space-y-4">
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">Nama Properti *</label>
            <input v-model="propertyForm.name" type="text" required class="w-full px-3 py-2 text-sm border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Contoh: Kost Melati Indah" />
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">Tipe Properti *</label>
            <select v-model="propertyForm.type" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500">
              <option value="kost">Kost</option>
              <option value="apartment">Apartemen</option>
              <option value="contract_house">Kontrakan</option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">Alamat Lengkap *</label>
            <textarea v-model="propertyForm.address" required rows="3" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Alamat properti..."></textarea>
          </div>
          <div class="flex justify-end gap-2 pt-2">
            <button type="button" @click="showPropertyModal = false" class="px-4 py-2 text-xs font-semibold text-slate-600 border border-slate-300 rounded-xl hover:bg-slate-50 transition cursor-pointer">Batal</button>
            <button type="submit" class="px-4 py-2 text-xs font-bold bg-blue-600 text-white rounded-xl hover:bg-blue-700 transition cursor-pointer">Simpan</button>
          </div>
        </form>
      </div>
    </div>

    <!-- MODAL UNIT KAMAR (TAMBAH / EDIT) -->
    <div v-if="showUnitModal" class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4 z-50">
      <div class="bg-white rounded-2xl p-6 w-full max-w-md shadow-xl">
        <h3 class="font-bold text-lg text-slate-800 mb-4">{{ isEditUnit ? 'Edit Unit Kamar' : 'Tambah Unit Kamar' }}</h3>
        <form @submit.prevent="saveUnit" class="space-y-4">
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">Nomor Unit / Kamar *</label>
            <input v-model="unitForm.unit_number" type="text" required class="w-full px-3 py-2 text-sm border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-emerald-500" placeholder="Contoh: 101" />
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">Tipe Unit *</label>
            <input v-model="unitForm.type" type="text" required class="w-full px-3 py-2 text-sm border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-emerald-500" placeholder="Contoh: Deluxe / Standard" />
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">Harga Sewa Bulanan (Rp) *</label>
            <input v-model="unitForm.monthly_price" type="number" required class="w-full px-3 py-2 text-sm border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-emerald-500" />
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">Status Unit *</label>
            <select v-model="unitForm.status" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-emerald-500">
              <option value="available">Tersedia (Available)</option>
              <option value="occupied">Terisi (Occupied)</option>
              <option value="maintenance">Perbaikan (Maintenance)</option>
            </select>
          </div>
          <div class="flex justify-end gap-2 pt-2">
            <button type="button" @click="showUnitModal = false" class="px-4 py-2 text-xs font-semibold text-slate-600 border border-slate-300 rounded-xl hover:bg-slate-50 transition cursor-pointer">Batal</button>
            <button type="submit" class="px-4 py-2 text-xs font-bold bg-emerald-600 text-white rounded-xl hover:bg-emerald-700 transition cursor-pointer">Simpan Unit</button>
          </div>
        </form>
      </div>
    </div>

    <!-- MODAL SEWAKAN UNIT (RESPONSIVE MOBILE & LIVE TOTAL) -->
    <div v-if="showLeaseModal" class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-3 sm:p-4 z-50 overflow-y-auto">
      <div class="bg-white rounded-2xl p-4 sm:p-6 w-full max-w-lg shadow-xl my-6 max-h-[90vh] flex flex-col">

        <!-- Header Modal -->
        <div class="flex items-center gap-3 border-b border-slate-100 pb-4 mb-4 shrink-0">
          <div class="w-10 h-10 bg-blue-50 text-blue-600 rounded-xl flex items-center justify-center font-bold shrink-0">
            <FileText class="w-5 h-5" />
          </div>
          <div class="overflow-hidden">
            <h3 class="font-bold text-base sm:text-lg text-slate-800 truncate">Kontrak Sewa Unit {{ selectedUnitForLease?.unit_number }}</h3>
            <p class="text-xs text-slate-500 truncate">Pilih penyewa terdaftar atau buat akun penyewa baru.</p>
          </div>
        </div>

        <!-- Form Container Scrollable -->
        <form @submit.prevent="saveLease" class="space-y-4 overflow-y-auto pr-1 flex-1">
          <!-- Pilihan Mode Tenant (Existing / New) -->
          <div class="flex gap-2 bg-slate-100 p-1.5 rounded-xl">
            <button
              type="button"
              @click="tenantMode = 'new'; selectedTenantId = '';"
              :class="['flex-1 py-2 text-[11px] sm:text-xs font-bold rounded-lg transition cursor-pointer px-2 text-center', tenantMode === 'new' ? 'bg-white text-blue-600 shadow-sm' : 'text-slate-600']"
            >
              + Buat Penyewa Baru
            </button>
            <button
              type="button"
              @click="tenantMode = 'existing'"
              :class="['flex-1 py-2 text-[11px] sm:text-xs font-bold rounded-lg transition cursor-pointer px-2 text-center', tenantMode === 'existing' ? 'bg-white text-blue-600 shadow-sm' : 'text-slate-600']"
            >
              📂 Pilih Penyewa Terdaftar
            </button>
          </div>

          <!-- Dropdown Jika Pilih Tenant Existing -->
          <div v-if="tenantMode === 'existing'">
            <label class="block text-xs font-bold text-slate-600 mb-1">Pilih Penyewa *</label>
            <select v-model="selectedTenantId" @change="handleSelectExistingTenant" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none bg-white">
              <option value="">-- Pilih Penyewa --</option>
              <option
                v-for="t in existingTenants"
                :key="t.id"
                :value="t.id"
                :disabled="Boolean(getActiveLease(t))"
              >
                {{ t.name }} ({{ t.email }}){{ getActiveLease(t) ? ` — Sedang menyewa ${getActiveLease(t).unit?.property?.name || 'properti'} / Unit ${getActiveLease(t).unit?.unit_number || '-'}` : '' }}
              </option>
            </select>
            <p v-if="existingTenants.some(getActiveLease)" class="mt-2 text-[11px] text-amber-700">
              Penyewa yang sedang memiliki sewa aktif tidak dapat dipilih. Selesaikan sewa aktifnya terlebih dahulu.
            </p>
          </div>

          <!-- Detail Informasi Penyewa -->
          <div class="space-y-3 pt-2">
            <h4 class="text-xs font-bold text-blue-600 uppercase tracking-wider">Informasi Penyewa</h4>
            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">Nama Lengkap *</label>
              <input v-model="leaseForm.name" type="text" required class="w-full px-3 py-2 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none" placeholder="Contoh: Ani Rahmawati" />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Email (Login) *</label>
                <input v-model="leaseForm.email" type="email" required class="w-full px-3 py-2 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none" placeholder="ani@mail.com" />
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">No. WhatsApp / HP *</label>
                <input v-model="leaseForm.phone_number" type="text" required class="w-full px-3 py-2 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none" placeholder="081234567890" />
              </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">No. KTP / Identitas</label>
                <input v-model="leaseForm.identity_card_number" type="text" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none" placeholder="351501..." />
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Kontak Darurat</label>
                <input v-model="leaseForm.emergency_contact" type="text" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none" placeholder="Budi (Orang Tua) - 081..." />
              </div>
            </div>
          </div>

          <!-- Periode Sewa & Kalkulator Total Tagihan -->
          <div class="space-y-3 pt-2 border-t border-slate-100">
            <h4 class="text-xs font-bold text-blue-600 uppercase tracking-wider">Periode Sewa</h4>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Tanggal Mulai (Check-in) *</label>
                <input v-model="leaseForm.start_date" type="date" required class="w-full px-3 py-2 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none" />
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Tanggal Selesai (Check-out) *</label>
                <input v-model="leaseForm.end_date" type="date" required class="w-full px-3 py-2 text-sm border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none" />
              </div>
            </div>
            <p v-if="billingDatePreview" class="text-xs text-blue-700">
              Tagihan pertama jatuh tempo pada tanggal tengah masa sewa: <strong>{{ billingDatePreview }}</strong>.
            </p>

            <!-- RINGKASAN TOTAL TAGIHAN (LIVE CALCULATOR) -->
            <div v-if="leaseCalculation.total > 0" class="bg-blue-50 border border-blue-200 p-3.5 rounded-xl space-y-1 mt-3">
              <div class="text-xs text-blue-800 font-medium flex justify-between">
                <span>Rincian Durasi:</span>
                <span class="font-bold">
                  <template v-if="leaseCalculation.months > 0">{{ leaseCalculation.months }} Bulan </template>
                  <template v-if="leaseCalculation.days > 0">{{ leaseCalculation.days }} Hari</template>
                </span>
              </div>
              <div class="text-sm font-extrabold text-blue-900 flex justify-between pt-1 border-t border-blue-200/60">
                <span>Total Tagihan Pertama:</span>
                <span class="text-blue-700">Rp {{ leaseCalculation.total.toLocaleString('id-ID') }}</span>
              </div>
            </div>
          </div>
        </form>

        <!-- Footer Tombol -->
        <div class="flex items-center justify-end gap-2 pt-4 mt-4 border-t border-slate-100 shrink-0">
          <button type="button" @click="showLeaseModal = false" class="px-4 py-2 text-xs font-semibold text-slate-600 border border-slate-300 rounded-xl hover:bg-slate-50 transition cursor-pointer">Batal</button>
          <button type="button" @click="saveLease" class="px-5 py-2 text-xs font-bold bg-blue-600 text-white rounded-xl hover:bg-blue-700 transition shadow-md cursor-pointer">Simpan & Sewakan</button>
        </div>

      </div>
    </div>
  </div>
</template>
