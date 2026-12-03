<script setup>
import { ref, computed, onMounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api from '../../api/axios';
import { ArrowLeft, Printer } from 'lucide-vue-next';
import html2pdf from 'html2pdf.js';
import { formatIndonesianDate, getCalendarDayDifference } from '../../utils/date';

const route = useRoute();
const router = useRouter();
const invoice = ref(null);
const currentUser = ref(null);
const landlordSettings = ref(null);
const loading = ref(true);

const fetchInvoiceDetail = async () => {
  try {
    const [invoiceRes, userRes, settingsRes] = await Promise.all([
      api.get(`/invoices/${route.params.id}`),
      api.get('/user').catch(() => ({ data: { name: 'Landlord / Pengelola' } })),
      api.get('/settings').catch(() => ({ data: { data: null } }))
    ]);

    invoice.value = invoiceRes.data.data;
    currentUser.value = userRes.data.data || userRes.data;
    landlordSettings.value = settingsRes.data.data || null;
  } catch (err) {
    console.error('Gagal memuat detail kwitansi:', err);
  } finally {
    loading.value = false;
  }
};

const rentalDaysCount = computed(() => {
  if (!invoice.value?.lease?.start_date || !invoice.value?.lease?.end_date) return 0;

  const diffDays = getCalendarDayDifference(
    invoice.value.lease.start_date,
    invoice.value.lease.end_date
  );
  if (diffDays === null) return 0;

  return Math.abs(diffDays) > 0 ? Math.abs(diffDays) : 1;
});

// Helper URL Logo
const landlordLogoUrl = computed(() => {
  const path = landlordSettings.value?.logo_path;
  if (!path) return null;
  return path.startsWith('http') ? path : `/storage/${path}`;
});

// Fungsi Download PDF menggunakan html2pdf.js
const downloadPdf = () => {
  const element = document.getElementById('receipt-element');
  const options = {
    margin:       10,
    filename:     `Kwitansi-${invoice.value?.invoice_number || 'Pembayaran'}.pdf`,
    image:        { type: 'jpeg', quality: 0.98 },
    html2canvas:  { scale: 2, useCORS: true, logging: false, letterRendering: true },
    jsPDF:        { unit: 'mm', format: 'a4', orientation: 'portrait' }
  };

  html2pdf().from(element).set(options).save();
};

onMounted(() => {
  fetchInvoiceDetail();
});
</script>

<template>
  <div style="max-width: 768px; margin: 0 auto; padding-bottom: 48px; font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;">
    <!-- Tombol Navigasi (Hilang saat didownload/diprint) -->
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;" class="print:hidden">
      <button
        @click="router.push('/invoices')"
        style="display: flex; align-items: center; gap: 8px; padding: 8px 16px; background: #f1f5f9; color: #334155; font-size: 12px; font-weight: bold; border-radius: 12px; border: none; cursor: pointer;"
      >
        <ArrowLeft style="width: 16px; height: 16px;" /> Kembali ke Daftar Tagihan
      </button>

      <button
        @click="downloadPdf"
        style="display: flex; align-items: center; gap: 8px; padding: 10px 20px; background: #2563eb; color: #ffffff; font-size: 12px; font-weight: bold; border-radius: 12px; border: none; cursor: pointer; box-shadow: 0 1px 2px rgba(0,0,0,0.05);"
      >
        <Printer style="width: 16px; height: 16px;" /> Cetak / Unduh PDF
      </button>
    </div>

    <!-- Area Loading -->
    <div v-if="loading" style="background: #ffffff; padding: 48px; text-align: center; border-radius: 16px; border: 1px solid #e2e8f0; color: #94a3b8;">
      Memuat data kwitansi...
    </div>

    <!-- Area Kwitansi Utama (id="receipt-element") -->
    <div v-else-if="invoice" id="receipt-element" style="background: #ffffff; padding: 40px; border-radius: 16px; border: 1px solid #e2e8f0; color: #0f172a;">

      <!-- 1. Header Kwitansi dengan Logo & Informasi Perusahaan Pemilik -->
      <table style="width: 100%; border-collapse: collapse; border-bottom: 1px solid #e2e8f0; padding-bottom: 16px; margin-bottom: 24px;">
        <tr>
          <!-- Kolom Logo & Nama Bisnis (Kiri) -->
          <td style="vertical-align: middle; width: 60%;">
            <div style="display: flex; align-items: center; gap: 12px;">
              <!-- Logo Perusahaan -->
              <div v-if="landlordLogoUrl" style="width: 48px; height: 48px; border-radius: 10px; overflow: hidden; border: 1px solid #e2e8f0; flex-shrink: 0; background: #f8fafc;">
                <img :src="landlordLogoUrl" alt="Logo" style="width: 100%; height: 100%; object-fit: cover;" />
              </div>
              <div>
                <div style="font-size: 15px; font-weight: 900; color: #0f172a; text-transform: uppercase;">
                  {{ landlordSettings?.company_name || 'Property Management' }}
                </div>
                <div style="font-size: 10px; color: #64748b; margin-top: 2px; max-width: 280px; line-height: 1.3;">
                  {{ landlordSettings?.company_address || 'Alamat Kantor Pengelola Properti' }}
                </div>
                <div style="font-size: 10px; color: #475569; margin-top: 2px;">
                  📞 {{ landlordSettings?.phone_number || currentUser?.phone_number || '-' }} | ✉️ {{ landlordSettings?.email || currentUser?.email || '-' }}
                </div>
              </div>
            </div>
          </td>

          <!-- Kolom Judul Kwitansi & Status (Kanan) -->
          <td style="vertical-align: middle; text-align: right; width: 40%;">
            <div style="font-size: 16px; font-weight: 900; color: #2563eb; letter-spacing: -0.025em; line-height: 1.2;">
              KWITANSI PEMBAYARAN
            </div>
            <div style="font-size: 11px; color: #64748b; margin-top: 4px;">No. Ref: <span style="font-family: monospace; font-weight: bold; color: #334155;">{{ invoice.invoice_number }}</span></div>
            <div style="margin-top: 8px;">
              <span :style="{
                display: 'inline-block',
                padding: '6px 14px 5px 14px',
                borderRadius: '20px',
                fontSize: '10px',
                fontWeight: 'bold',
                lineHeight: '1',
                border: '1px solid',
                backgroundColor: invoice.status === 'PAID' ? '#d1fae5' : invoice.status === 'EXPIRED' ? '#f1f5f9' : '#ffe4e6',
                color: invoice.status === 'PAID' ? '#065f46' : invoice.status === 'EXPIRED' ? '#334155' : '#9f1239',
                borderColor: invoice.status === 'PAID' ? '#a7f3d0' : invoice.status === 'EXPIRED' ? '#cbd5e1' : '#fbcfe8'
              }">
                {{ invoice.status === 'PAID' ? '✓ PAID (LUNAS)' : invoice.status }}
              </span>
            </div>
            <div style="font-size: 10px; color: #94a3b8; margin-top: 4px;">Jatuh Tempo: {{ formatIndonesianDate(invoice.due_date) }}</div>
          </td>
        </tr>
      </table>

      <!-- 2. Info Properti & Penyewa -->
      <table style="width: 100%; border-collapse: collapse; margin-bottom: 24px;">
        <tr>
          <!-- Kotak Informasi Properti (Kiri) -->
          <td style="width: 48%; vertical-align: top; padding: 14px; border: 1px solid #e2e8f0; border-radius: 12px; background-color: #ffffff;">
            <div style="font-size: 9px; font-weight: bold; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 6px;">INFORMASI PROPERTI</div>
            <div style="font-size: 13px; font-weight: bold; color: #1e293b; margin-bottom: 6px;">
              🏢 {{ invoice.lease?.unit?.property?.name || '-' }}
            </div>
            <div style="font-size: 11px; color: #475569; margin-bottom: 3px;">
              Unit Kamar: <b>No. {{ invoice.lease?.unit?.unit_number }}</b> (Tipe: {{ invoice.lease?.unit?.type || '-' }})
            </div>
            <div style="font-size: 10px; color: #64748b;">
              {{ invoice.lease?.unit?.property?.address || '-' }}
            </div>
          </td>

          <!-- Spacer Tengah -->
          <td style="width: 4%;"></td>

          <!-- Kotak Informasi Penyewa (Kanan) -->
          <td style="width: 48%; vertical-align: top; padding: 14px; border: 1px solid #e2e8f0; border-radius: 12px; background-color: #ffffff;">
            <div style="font-size: 9px; font-weight: bold; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 6px;">DITERIMA DARI (PENYEWA)</div>
            <div style="font-size: 13px; font-weight: bold; color: #1e293b; margin-bottom: 6px;">
              👤 {{ invoice.lease?.tenant?.name || '-' }}
            </div>
            <div style="font-size: 11px; color: #475569; margin-bottom: 3px;">
              Email: {{ invoice.lease?.tenant?.email || '-' }}
            </div>
            <div style="font-size: 11px; color: #475569;">
              No. HP: {{ invoice.lease?.tenant?.phone_number || '-' }}
            </div>
          </td>
        </tr>
      </table>

      <!-- 3. Rincian Biaya & Durasi Hari Sewa -->
      <table style="width: 100%; border-collapse: collapse; margin-bottom: 24px;">
        <tr>
          <td style="font-size: 11px; font-weight: bold; color: #94a3b8; text-transform: uppercase; padding-bottom: 12px; vertical-align: middle;">
            RINCIAN TAGIHAN SEWA
          </td>
          <td style="text-align: right; padding-bottom: 12px; vertical-align: middle;">
            <div style="display: inline-block; padding: 8px 14px 7px 14px; border-radius: 8px; font-size: 11px; font-weight: 600; line-height: 1; color: #1d4ed8; background: #eff6ff; border: 1px solid #bfdbfe;">
              📅 Total Durasi Sewa: {{ rentalDaysCount }} Hari
            </div>
          </td>
        </tr>

        <!-- Tabel Rincian Biaya -->
        <tr>
          <td colspan="2">
            <table style="width: 100%; border-collapse: collapse; font-size: 11px;">
              <thead>
                <tr style="border-bottom: 1px solid #cbd5e1; color: #64748b; font-weight: bold; text-align: left;">
                  <th style="padding: 8px 0; font-size: 11px;">Deskripsi Periode / Unit</th>
                  <th style="padding: 8px 0; text-align: right; font-size: 11px;">Jumlah</th>
                </tr>
              </thead>
              <tbody style="color: #334155;">
                <tr style="border-bottom: 1px solid #f1f5f9;">
                  <td style="padding: 10px 0;">
                    <div style="font-weight: bold; font-size: 12px; color: #1e293b;">Sewa Unit No. {{ invoice.lease?.unit?.unit_number }}</div>
                    <div style="font-size: 10px; color: #64748b; margin-top: 2px;">Periode: {{ formatIndonesianDate(invoice.lease?.start_date) }} s/d {{ formatIndonesianDate(invoice.lease?.end_date) }} ({{ rentalDaysCount }} Hari)</div>
                  </td>
                  <td style="padding: 10px 0; text-align: right; font-weight: 600; font-size: 12px;">Rp {{ Number(invoice.amount || 0).toLocaleString('id-ID') }}</td>
                </tr>
                <tr v-if="invoice.penalty_amount > 0" style="border-bottom: 1px solid #f1f5f9; color: #e11d48;">
                  <td style="padding: 10px 0;">Denda / Penalti Keterlambatan</td>
                  <td style="padding: 10px 0; text-align: right; font-weight: 600; font-size: 12px;">Rp {{ Number(invoice.penalty_amount).toLocaleString('id-ID') }}</td>
                </tr>
              </tbody>
              <tfoot>
                <tr style="border-top: 2px solid #0f172a; font-size: 13px; font-weight: 900; color: #0f172a;">
                  <td style="padding: 12px 0;">TOTAL PEMBAYARAN</td>
                  <td style="padding: 12px 0; text-align: right; font-size: 14px;">Rp {{ Number(Number(invoice.amount || 0) + Number(invoice.penalty_amount || 0)).toLocaleString('id-ID') }}</td>
                </tr>
              </tfoot>
            </table>
          </td>
        </tr>
      </table>

      <!-- 4. Tanda Tangan / Footer Kwitansi -->
      <table style="width: 100%; border-collapse: collapse; margin-top: 30px; font-size: 11px;">
        <tr>
          <td style="width: 40%; vertical-align: bottom; color: #64748b;">
            <div style="font-size: 10px; font-weight: bold; color: #94a3b8; margin-bottom: 2px;">Catatan:</div>
            <div style="font-size: 10px; font-style: italic; color: #64748b;">Kwitansi ini sah diterbitkan secara elektronik oleh sistem Property Management.</div>
          </td>
          <td style="width: 60%; vertical-align: bottom; text-align: right;">
            <div style="margin-bottom: 2px; color: #334155;">Disetujui Oleh,</div>
            <div style="font-weight: bold; color: #1e293b; margin-bottom: 30px;">{{ landlordSettings?.company_name || 'Landlord / Pengelola' }}</div>
            <div style="font-size: 13px; font-weight: 900; color: #0f172a; text-decoration: underline; margin-bottom: 2px;">{{ currentUser?.name || 'Landlord' }}</div>
            <div style="font-size: 9px; color: #94a3b8;">Authorized Manager</div>
          </td>
        </tr>
      </table>

    </div>
  </div>
</template>
