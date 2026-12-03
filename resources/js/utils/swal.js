import Swal from 'sweetalert2';

export const showToast = (icon, title) => {
  Swal.fire({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 3000,
    timerProgressBar: true,
    icon: icon, // 'success', 'error', 'warning', 'info'
    title: title
  });
};

export const showConfirm = async (title, text, confirmButtonText = 'Ya, Lanjutkan!') => {
  const result = await Swal.fire({
    title: title,
    text: text,
    icon: 'warning',
    showCancelButton: true,
    confirmButtonColor: '#2563eb', // Warna biru (Tailwind blue-600)
    cancelButtonColor: '#e11d48',   // Warna merah (Tailwind rose-600)
    confirmButtonText: confirmButtonText,
    cancelButtonText: 'Batal'
  });
  return result.isConfirmed;
};

export const showAlert = (icon, title, text) => {
  Swal.fire({
    icon: icon,
    title: title,
    text: text,
    confirmButtonColor: '#2563eb'
  });
};
