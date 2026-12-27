import * as bootstrap from 'bootstrap';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { showToast, t } from './ui';

let map;
let propertyMarker;
let destinationMarker;
let distanceLine;
let propertyLocation = null;
let propertyName = '';

const markerIcon = (className) => L.divIcon({
    className: `property-map-marker ${className}`,
    html: '<span aria-hidden="true"></span>',
    iconSize: [26, 26],
    iconAnchor: [13, 13],
});

function validCoordinates(latitude, longitude) {
    return Number.isFinite(latitude) && Number.isFinite(longitude)
        && latitude >= -90 && latitude <= 90 && longitude >= -180 && longitude <= 180;
}

function requestLocation(onSuccess, button) {
    if (!navigator.geolocation) {
        showToast(t('Your browser could not determine your location. Enter coordinates instead.'), 'warning');
        return;
    }
    const original = button?.innerHTML;
    if (button) {
        button.disabled = true;
        button.textContent = t('Finding your location…');
    }
    navigator.geolocation.getCurrentPosition(
        (position) => {
            onSuccess(position.coords.latitude, position.coords.longitude);
            if (button) {
                button.disabled = false;
                button.innerHTML = original;
            }
        },
        () => {
            showToast(t('Your browser could not determine your location. Enter coordinates instead.'), 'warning');
            if (button) {
                button.disabled = false;
                button.innerHTML = original;
            }
        },
        { enableHighAccuracy: true, timeout: 12000, maximumAge: 60000 },
    );
}

export function initCurrentLocation(root = document) {
    root.querySelectorAll('[data-use-current-location]:not([data-location-ready])').forEach((button) => {
        button.dataset.locationReady = 'true';
        button.addEventListener('click', () => {
            const latitude = document.querySelector(button.dataset.latitudeTarget);
            const longitude = document.querySelector(button.dataset.longitudeTarget);
            if (!latitude || !longitude) return;
            requestLocation((lat, lng) => {
                latitude.value = lat.toFixed(7);
                longitude.value = lng.toFixed(7);
                latitude.dispatchEvent(new Event('input', { bubbles: true }));
                const feedback = button.closest('.row')?.querySelector('[data-location-feedback]');
                if (feedback) feedback.textContent = `${lat.toFixed(7)}, ${lng.toFixed(7)}`;
                showToast(t('Current location coordinates added.'), 'success');
            }, button);
        });
    });
}

function ensureMap() {
    if (map) {
        window.setTimeout(() => map.invalidateSize(), 80);
        return;
    }
    map = L.map('propertyMap', { scrollWheelZoom: false });
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>',
    }).addTo(map);
    map.setView([propertyLocation.lat, propertyLocation.lng], 15);
}

function renderPropertyMarker() {
    if (!map || !propertyLocation) return;
    if (propertyMarker) propertyMarker.remove();
    const popup = document.createElement('span');
    popup.textContent = propertyName;
    propertyMarker = L.marker([propertyLocation.lat, propertyLocation.lng], { icon: markerIcon('property') })
        .addTo(map)
        .bindPopup(popup);
    map.setView([propertyLocation.lat, propertyLocation.lng], 15);
}

function setProperty(button) {
    const lat = Number.parseFloat(button.dataset.latitude);
    const lng = Number.parseFloat(button.dataset.longitude);
    if (!validCoordinates(lat, lng)) return false;
    propertyLocation = { lat, lng };
    propertyName = button.dataset.propertyName || t('Property location');
    document.querySelector('#mapPropertyName').textContent = propertyName;
    document.querySelector('#mapOpenStreetMap').href = `https://www.openstreetmap.org/?mlat=${lat}&mlon=${lng}#map=15/${lat}/${lng}`;
    document.querySelector('#mapDistance').textContent = '';
    document.querySelector('#mapDirections').classList.add('d-none');
    if (destinationMarker) { destinationMarker.remove(); destinationMarker = null; }
    if (distanceLine) { distanceLine.remove(); distanceLine = null; }

    return true;
}

function showMap() {
    const modalElement = document.querySelector('#propertyMapModal');
    const modal = bootstrap.Modal.getOrCreateInstance(modalElement);
    modalElement.addEventListener('shown.bs.modal', () => {
        try {
            ensureMap();
            renderPropertyMarker();
        } catch (error) {
            showToast(t('The interactive map could not be loaded. Use OpenStreetMap instead.'), 'warning');
        }
    }, { once: true });
    modal.show();
}

async function findDestination() {
    const input = document.querySelector('#mapDestination');
    const query = input.value.trim();
    if (!query) {
        showToast(t('Enter a destination or use your current location.'), 'warning');
        input.focus();
        return false;
    }
    const button = document.querySelector('#mapFindDestination');
    button.disabled = true;
    try {
        const url = new URL('https://nominatim.openstreetmap.org/search');
        url.searchParams.set('format', 'jsonv2');
        url.searchParams.set('limit', '1');
        url.searchParams.set('q', query);
        const response = await fetch(url, { headers: { Accept: 'application/json', 'Accept-Language': document.documentElement.lang || 'en' } });
        if (!response.ok) throw new Error('Location search unavailable');
        const results = await response.json();
        if (!results.length) {
            showToast(t('Destination not found. Try a more specific place or enter coordinates.'), 'warning');
            return false;
        }
        document.querySelector('#mapDestinationLatitude').value = Number.parseFloat(results[0].lat).toFixed(7);
        document.querySelector('#mapDestinationLongitude').value = Number.parseFloat(results[0].lon).toFixed(7);
        input.value = results[0].display_name;
        showToast(t('Destination coordinates added.'), 'success');

        return true;
    } catch (error) {
        showToast(t('Location search is unavailable. Enter latitude and longitude instead.'), 'warning');
        return false;
    } finally {
        button.disabled = false;
    }
}

function haversineDistance(from, to) {
    const earthRadius = 6371;
    const radians = (degrees) => degrees * Math.PI / 180;
    const latitudeDelta = radians(to.lat - from.lat);
    const longitudeDelta = radians(to.lng - from.lng);
    const a = Math.sin(latitudeDelta / 2) ** 2
        + Math.cos(radians(from.lat)) * Math.cos(radians(to.lat)) * Math.sin(longitudeDelta / 2) ** 2;

    return earthRadius * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
}

function calculateDistance() {
    const lat = Number.parseFloat(document.querySelector('#mapDestinationLatitude').value);
    const lng = Number.parseFloat(document.querySelector('#mapDestinationLongitude').value);
    if (!propertyLocation || !validCoordinates(lat, lng)) {
        showToast(t('Enter a destination or use your current location.'), 'warning');
        return;
    }
    const destination = { lat, lng };
    const kilometres = haversineDistance(propertyLocation, destination);
    const miles = kilometres * 0.621371;
    document.querySelector('#mapDistance').textContent = `${t('Straight-line distance')}: ${kilometres.toLocaleString(undefined, { maximumFractionDigits: 2 })} km / ${miles.toLocaleString(undefined, { maximumFractionDigits: 2 })} mi`;
    const directions = document.querySelector('#mapDirections');
    directions.href = `https://www.openstreetmap.org/directions?from=${propertyLocation.lat}%2C${propertyLocation.lng}&to=${lat}%2C${lng}`;
    directions.classList.remove('d-none');
    if (map) {
        if (destinationMarker) destinationMarker.remove();
        if (distanceLine) distanceLine.remove();
        destinationMarker = L.marker([lat, lng], { icon: markerIcon('destination') }).addTo(map);
        distanceLine = L.polyline([[propertyLocation.lat, propertyLocation.lng], [lat, lng]], { color: '#0064e6', weight: 3 }).addTo(map);
        map.fitBounds(distanceLine.getBounds(), { padding: [45, 45], maxZoom: 16 });
    }
}

export function initMaps(root = document) {
    root.querySelectorAll('[data-open-map]:not([data-map-ready])').forEach((button) => {
        button.dataset.mapReady = 'true';
        button.addEventListener('click', () => {
            if (!setProperty(button)) return;
            const parent = button.closest('.modal');
            if (parent) {
                const instance = bootstrap.Modal.getOrCreateInstance(parent);
                parent.addEventListener('hidden.bs.modal', showMap, { once: true });
                instance.hide();
            } else showMap();
        });
    });

    const form = document.querySelector('#propertyDistanceForm');
    if (form && form.dataset.ready !== 'true') {
        form.dataset.ready = 'true';
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const hasCoordinates = document.querySelector('#mapDestinationLatitude').value && document.querySelector('#mapDestinationLongitude').value;
            if (!hasCoordinates && document.querySelector('#mapDestination').value.trim()) {
                const found = await findDestination();
                if (!found) return;
            }
            calculateDistance();
        });
        document.querySelector('#mapFindDestination').addEventListener('click', findDestination);
        document.querySelector('#mapUseLocation').addEventListener('click', (event) => {
            requestLocation((lat, lng) => {
                document.querySelector('#mapDestinationLatitude').value = lat.toFixed(7);
                document.querySelector('#mapDestinationLongitude').value = lng.toFixed(7);
                document.querySelector('#mapDestination').value = t('My current location');
                calculateDistance();
            }, event.currentTarget);
        });
    }
}
