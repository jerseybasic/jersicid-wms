// ============================================
// PASSKEY (sidik jari, Face ID, PIN HP)
// Pembungkus kecil navigator.credentials untuk paket laragear/webauthn:
// server mengirim data biner sebagai base64url, browser butuh ArrayBuffer.
// ============================================

const toBuffer = (value) => {
    const base64 = value.replace(/-/g, '+').replace(/_/g, '/');
    const padded = base64 + '='.repeat((4 - (base64.length % 4)) % 4);
    return Uint8Array.from(atob(padded), (c) => c.charCodeAt(0)).buffer;
};

const toBase64Url = (buffer) => {
    let binary = '';
    new Uint8Array(buffer).forEach((b) => { binary += String.fromCharCode(b); });
    return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
};

/** Pesan yang mudah dipahami untuk pengguna */
export class PasskeyError extends Error {
    constructor(message, data = {}) {
        super(message);
        this.data = data;
    }
}

async function post(url, body = {}) {
    let response;
    try {
        response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
            },
            body: JSON.stringify(body),
        });
    } catch (e) {
        throw new PasskeyError('Tidak ada koneksi ke server. Periksa internet lalu coba lagi.');
    }

    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        if (response.status === 419) {
            throw new PasskeyError('Halaman sudah kedaluwarsa. Muat ulang halaman lalu coba lagi.');
        }
        if (response.status === 429) {
            throw new PasskeyError(data.message || 'Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi.');
        }
        const firstError = data.errors ? Object.values(data.errors).flat()[0] : null;
        throw new PasskeyError(data.message && !firstError ? data.message : (firstError || data.message || 'Gagal. Coba lagi.'), data);
    }

    return data;
}

function browserError(e, registering) {
    if (e instanceof PasskeyError) return e;
    switch (e?.name) {
        case 'NotAllowedError':
            return new PasskeyError('Dibatalkan atau waktu habis. Silakan coba lagi.');
        case 'InvalidStateError':
            return new PasskeyError(registering
                ? 'Perangkat ini sudah terdaftar untuk akun Anda.'
                : 'Passkey tidak dapat dipakai di perangkat ini.');
        case 'SecurityError':
            return new PasskeyError('Passkey hanya bisa dipakai lewat alamat HTTPS resmi WMS.');
        case 'NotSupportedError':
            return new PasskeyError('Perangkat ini belum mendukung passkey.');
        default:
            return new PasskeyError('Passkey gagal. Coba lagi, atau masuk dengan cara lain.');
    }
}

/** Browser mendukung passkey dan halaman dibuka lewat HTTPS (atau localhost) */
export function passkeySupported() {
    return !!(window.isSecureContext && window.PublicKeyCredential && navigator.credentials?.create);
}

/** Daftarkan perangkat ini untuk user yang sedang masuk */
export async function registerPasskey(optionsUrl, saveUrl, extra = {}) {
    if (!passkeySupported()) throw new PasskeyError('Browser atau alamat ini belum mendukung passkey (wajib HTTPS).');

    try {
        const options = await post(optionsUrl);
        const publicKey = {
            ...options,
            challenge: toBuffer(options.challenge),
            user: { ...options.user, id: new TextEncoder().encode(options.user.id) },
            excludeCredentials: (options.excludeCredentials || []).map((c) => ({ ...c, id: toBuffer(c.id) })),
        };

        const credential = await navigator.credentials.create({ publicKey });

        return await post(saveUrl, {
            ...extra,
            id: credential.id,
            rawId: toBase64Url(credential.rawId),
            type: credential.type,
            response: {
                clientDataJSON: toBase64Url(credential.response.clientDataJSON),
                attestationObject: toBase64Url(credential.response.attestationObject),
                transports: credential.response.getTransports?.() ?? [],
            },
        });
    } catch (e) {
        throw browserError(e, true);
    }
}

/** Masuk dengan passkey yang tersimpan di perangkat (tanpa mengetik email) */
export async function loginWithPasskey(optionsUrl, loginUrl, extra = {}) {
    if (!passkeySupported()) throw new PasskeyError('Browser atau alamat ini belum mendukung passkey (wajib HTTPS).');

    let credential = null;
    let rpId = window.location.hostname;
    try {
        const options = await post(optionsUrl);
        rpId = options.rpId || rpId;
        const publicKey = {
            ...options,
            challenge: toBuffer(options.challenge),
            allowCredentials: (options.allowCredentials || []).map((c) => ({ ...c, id: toBuffer(c.id) })),
        };

        credential = await navigator.credentials.get({ publicKey });

        return await post(loginUrl, {
            ...extra,
            id: credential.id,
            rawId: toBase64Url(credential.rawId),
            type: credential.type,
            response: {
                clientDataJSON: toBase64Url(credential.response.clientDataJSON),
                authenticatorData: toBase64Url(credential.response.authenticatorData),
                signature: toBase64Url(credential.response.signature),
                userHandle: credential.response.userHandle ? toBase64Url(credential.response.userHandle) : null,
            },
        });
    } catch (e) {
        // Passkey sisa (mis. dari pendaftaran yang gagal atau sudah dihapus di WMS) masih tersimpan di HP:
        // minta HP/Pengelola Sandi menghapusnya supaya tidak terpilih lagi (Chrome 132+, Safari 26+).
        if (e?.data?.unknown_credential && credential && window.PublicKeyCredential?.signalUnknownCredential) {
            try {
                await PublicKeyCredential.signalUnknownCredential({ rpId, credentialId: credential.id });
            } catch (ignored) { /* browser lama: abaikan */ }
        }
        throw browserError(e, false);
    }
}
