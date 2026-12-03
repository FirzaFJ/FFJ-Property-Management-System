const snapScriptPromises = new Map();

export const loadMidtransSnap = ({ clientKey, isProduction }) => {
  if (!clientKey) {
    return Promise.reject(new Error('Client Key Midtrans belum dikonfigurasi oleh pengelola.'));
  }

  const scriptUrl = isProduction
    ? 'https://app.midtrans.com/snap/snap.js'
    : 'https://app.sandbox.midtrans.com/snap/snap.js';
  const cacheKey = `${scriptUrl}:${clientKey}`;

  const matchingScript = Array.from(document.querySelectorAll('script[data-midtrans-key]'))
    .find((script) => script.dataset.midtransKey === clientKey && script.src === scriptUrl);

  if (window.snap?.pay && matchingScript) {
    return Promise.resolve(window.snap);
  }

  if (snapScriptPromises.has(cacheKey)) {
    return snapScriptPromises.get(cacheKey);
  }

  const scriptPromise = new Promise((resolve, reject) => {
    const existingScript = document.querySelector(`script[src="${scriptUrl}"]`);
    if (existingScript && existingScript.dataset.midtransKey !== clientKey) {
      reject(new Error('Konfigurasi Midtrans yang aktif berbeda dengan tagihan ini. Muat ulang halaman lalu coba kembali.'));
      return;
    }

    const script = existingScript || document.createElement('script');
    script.src = scriptUrl;
    script.dataset.midtransKey = clientKey;
    script.setAttribute('data-client-key', clientKey);
    script.async = true;

    script.addEventListener('load', () => {
      if (window.snap?.pay) {
        resolve(window.snap);
      } else {
        reject(new Error('SDK pembayaran Midtrans berhasil dimuat tetapi tidak menyediakan Snap.'));
      }
    }, { once: true });

    script.addEventListener('error', () => {
      script.remove();
      reject(new Error('Tidak dapat memuat layanan pembayaran Midtrans. Periksa koneksi internet lalu coba lagi.'));
    }, { once: true });

    if (!existingScript) {
      document.head.appendChild(script);
    }
  }).catch((error) => {
    snapScriptPromises.delete(cacheKey);
    throw error;
  });

  snapScriptPromises.set(cacheKey, scriptPromise);
  return scriptPromise;
};
