const syncInterval = 15_000;
let unsavedFormChanges = false;
let lastPageSync = Date.now();

document.addEventListener('input', (event) => {
    if (event.target.closest('form')) unsavedFormChanges = true;
});

document.addEventListener('change', (event) => {
    if (event.target.closest('form')) unsavedFormChanges = true;
});

document.addEventListener('submit', () => {
    unsavedFormChanges = false;
});

const setProfileLocation = async (config, latitudeValue, longitudeValue, recenter = false) => {
    const latitude = document.getElementById(config.latitudeInputId || config.latitudeInput);
    const longitude = document.getElementById(config.longitudeInputId || config.longitudeInput);
    const address = document.getElementById(config.addressInputId || config.addressInput);
    const city = document.getElementById(config.cityInputId || config.cityInput);
    const message = document.getElementById(config.locationMessageId || config.locationMessage);
    const latitudeNumber = Number(latitudeValue);
    const longitudeNumber = Number(longitudeValue);
    if (!latitude || !longitude || !Number.isFinite(latitudeNumber) || !Number.isFinite(longitudeNumber)) return;

    latitude.value = latitudeNumber.toFixed(7);
    longitude.value = longitudeNumber.toFixed(7);
    latitude.dispatchEvent(new Event('input', { bubbles: true }));
    longitude.dispatchEvent(new Event('input', { bubbles: true }));

    const mapElement = document.getElementById('profile-location-map');
    if (mapElement?._profileMap) {
        if (!mapElement._profileMarker) {
            mapElement._profileMarker = window.L.marker([latitudeNumber, longitudeNumber]).addTo(mapElement._profileMap);
        } else {
            mapElement._profileMarker.setLatLng([latitudeNumber, longitudeNumber]);
        }
        if (recenter) mapElement._profileMap.setView([latitudeNumber, longitudeNumber], 16);
    }

    if (message) message.textContent = 'Titik tersimpan. Sedang mencari alamat...';
    const reverseUrl = config.reverseUrl || mapElement?.dataset.reverseUrl;
    const csrfToken = config.csrfToken || mapElement?.dataset.csrfToken;
    if (!reverseUrl) return;

    try {
        const response = await fetch(reverseUrl, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken || '',
            },
            body: JSON.stringify({ latitude: latitudeNumber, longitude: longitudeNumber }),
        });
        const result = await response.json();
        if (!response.ok) throw new Error(result.message || 'Alamat tidak dapat ditemukan.');
        if (address && result.data?.address) {
            address.value = result.data.address;
            address.dispatchEvent(new Event('input', { bubbles: true }));
        }
        if (city && result.data?.city) {
            city.value = result.data.city;
            city.dispatchEvent(new Event('input', { bubbles: true }));
        }
        if (message) message.textContent = 'Alamat dan kota berhasil diperbarui dari titik peta. Simpan perubahan profil.';
    } catch (error) {
        if (message) message.textContent = `${error.message || 'Alamat otomatis belum tersedia.'} Anda tetap bisa menulis alamat sendiri.`;
    }
};

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-use-current-location]');
    if (!button) return;

    const message = document.getElementById(button.dataset.locationMessage);
    const latitude = document.getElementById(button.dataset.latitudeInput);
    const longitude = document.getElementById(button.dataset.longitudeInput);
    if (!navigator.geolocation) {
        if (message) message.textContent = 'Perangkat ini tidak menyediakan GPS browser.';
        return;
    }

    button.disabled = true;
    if (message) message.textContent = 'Meminta izin dan membaca lokasi GPS...';
    navigator.geolocation.getCurrentPosition(async (position) => {
        try {
            await setProfileLocation(button.dataset, position.coords.latitude, position.coords.longitude, true);
        } finally {
            button.disabled = false;
        }
    }, (error) => {
        button.disabled = false;
        if (message) message.textContent = error.message || 'Lokasi tidak dapat dibaca. Periksa izin GPS perangkat.';
    }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
});

const refreshWorkspace = () => {
    if (document.visibilityState !== 'visible') return;
    if (unsavedFormChanges) return;
    if (document.querySelector('.menu-editor[open], .menu-editor-open')) return;

    lastPageSync = Date.now();
    window.location.reload();
};

window.setInterval(refreshWorkspace, syncInterval);

const initAccountRoleFields = () => {
    const roleSelect = document.querySelector('[data-account-role-select]');
    if (!roleSelect) return;

    const sections = document.querySelectorAll('[data-account-role-section]');
    const updateVisibility = () => {
        sections.forEach((section) => {
            section.hidden = section.dataset.accountRoleSection !== roleSelect.value;
        });
    };

    roleSelect.addEventListener('change', updateVisibility);
    updateVisibility();
};

initAccountRoleFields();

document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible' && Date.now() - lastPageSync >= syncInterval) {
        refreshWorkspace();
    }
});

const loadLeaflet = () => {
    if (window.L) return Promise.resolve(window.L);
    if (window.deliveryLeafletPromise) return window.deliveryLeafletPromise;

    const stylesheet = document.createElement('link');
    stylesheet.rel = 'stylesheet';
    stylesheet.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
    stylesheet.integrity = 'sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=';
    stylesheet.crossOrigin = '';
    document.head.appendChild(stylesheet);

    window.deliveryLeafletPromise = new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
        script.integrity = 'sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=';
        script.crossOrigin = '';
        script.onload = () => resolve(window.L);
        script.onerror = () => reject(new Error('Leaflet gagal dimuat'));
        document.head.appendChild(script);
    });

    return window.deliveryLeafletPromise;
};

const numberFromData = (value) => {
    if (value === undefined || value === null || value.trim() === '') return null;
    const number = Number(value);
    return Number.isFinite(number) ? number : null;
};

const initDeliveryMap = async () => {
    const element = document.querySelector('[data-target-latitude]');
    if (!element) return;

    const target = [
        numberFromData(element.dataset.targetLatitude),
        numberFromData(element.dataset.targetLongitude),
    ];
    const courier = [
        numberFromData(element.dataset.courierLatitude),
        numberFromData(element.dataset.courierLongitude),
    ];
    const message = document.getElementById('delivery-map-message');
    if (target.some((coordinate) => coordinate === null)) return;

    try {
        const L = await loadLeaflet();
        const hasCourier = courier.every((coordinate) => coordinate !== null);
        const map = L.map(element, { scrollWheelZoom: false });
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap contributors',
        }).addTo(map);

        const targetMarker = L.marker(target, {
            icon: L.divIcon({ className: 'delivery-marker delivery-marker-target', html: '<span>&#9679;</span>', iconSize: [28, 28], iconAnchor: [14, 14] }),
        }).addTo(map);
        const targetPopup = document.createElement('div');
        targetPopup.textContent = `${element.dataset.targetLabel}: ${element.dataset.targetAddress}`;
        targetMarker.bindPopup(targetPopup);

        const bounds = [target];
        if (hasCourier) {
            const courierMarker = L.marker(courier, {
                icon: L.divIcon({ className: 'delivery-marker delivery-marker-courier', html: '<span>&#9679;</span>', iconSize: [28, 28], iconAnchor: [14, 14] }),
            }).addTo(map);
            const courierPopup = document.createElement('div');
            courierPopup.textContent = 'Posisi GPS kurir';
            courierMarker.bindPopup(courierPopup);
            bounds.push(courier);
            L.polyline([courier, target], { color: '#6b2038', weight: 5, opacity: 0.8, dashArray: '8 8' }).addTo(map);
            if (message) message.textContent = `Kurir menuju ${element.dataset.targetAddress}. Posisi GPS diperbarui otomatis.`;
        } else if (message) {
            message.textContent = `Peta tujuan: ${element.dataset.targetAddress}. Menunggu GPS kurir dari aplikasi kurir.`;
        }

        map.fitBounds(L.latLngBounds(bounds).pad(0.25), { maxZoom: 15 });
        window.setTimeout(() => map.invalidateSize(), 0);
    } catch (error) {
        if (message) message.textContent = 'Peta tidak dapat dimuat. Periksa koneksi internet; alamat tujuan tetap tersedia di detail pesanan.';
    }
};

const initProfileLocationMap = async () => {
    const element = document.getElementById('profile-location-map');
    if (!element) return;

    const latitude = numberFromData(element.dataset.latitude);
    const longitude = numberFromData(element.dataset.longitude);
    const hasLocation = latitude !== null && longitude !== null;

    try {
        const L = await loadLeaflet();
        const map = L.map(element, { scrollWheelZoom: false }).setView(
            hasLocation ? [latitude, longitude] : [-6.9175, 107.6191],
            hasLocation ? 16 : 12,
        );
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap contributors',
        }).addTo(map);
        element._profileMap = map;
        if (hasLocation) element._profileMarker = L.marker([latitude, longitude]).addTo(map);

        map.on('click', (event) => {
            void setProfileLocation(element.dataset, event.latlng.lat, event.latlng.lng);
        });
        window.setTimeout(() => map.invalidateSize(), 0);
    } catch (error) {
        const message = document.getElementById(element.dataset.locationMessageId);
        if (message) message.textContent = 'Peta tidak dapat dimuat. Anda masih bisa menulis alamat secara manual.';
    }
};

initDeliveryMap();
initProfileLocationMap();
