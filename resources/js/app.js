import './bootstrap';
import * as bootstrap from 'bootstrap';
import {
    confirmAction,
    consumeFeedback,
    destroyEditors,
    initEditors,
    setTextareaValue,
    showToast,
    syncEditors,
    t,
} from './ui';

const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
window.axios.defaults.headers.common['X-CSRF-TOKEN'] = csrf;
const localizedLevel = (level) => t(level.charAt(0).toUpperCase() + level.slice(1));
const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

// Service worker and installation
let deferredInstallPrompt;
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}
window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    deferredInstallPrompt = event;
    document.querySelector('#nativeInstall')?.classList.remove('d-none');
});
document.querySelector('#nativeInstall')?.addEventListener('click', async () => {
    if (!deferredInstallPrompt) return;
    deferredInstallPrompt.prompt();
    await deferredInstallPrompt.userChoice;
    deferredInstallPrompt = null;
    bootstrap.Modal.getOrCreateInstance(document.querySelector('#installModal')).hide();
});
window.addEventListener('appinstalled', () => showToast(t(':application is installed on this device.', { application: window.AppSettings?.name || 'Property Manager' })));

// Network state
const updateNetworkStatus = () => {
    const status = document.querySelector('#networkStatus');
    if (!status) return;
    status.classList.toggle('offline', !navigator.onLine);
    status.querySelector('span:last-child').textContent = navigator.onLine ? status.dataset.onlineLabel || t('Online') : status.dataset.offlineLabel || t('Offline');
};
window.addEventListener('online', () => { updateNetworkStatus(); replayOutbox(); });
window.addEventListener('offline', updateNetworkStatus);
updateNetworkStatus();

// Listing draft writer
function initDraftWriter(root = document) {
    const draftButton = root.querySelector('#generateDescription');
    if (!draftButton || draftButton.dataset.ready === 'true') return;
    draftButton.dataset.ready = 'true';
    draftButton.addEventListener('click', async () => {
        const required = ['propertyName', 'propertyType', 'propertyCity'];
        const values = Object.fromEntries(required.map((id) => [id, document.querySelector(`#${id}`)?.value.trim()]));
        if (Object.values(values).some((value) => !value)) {
            showToast(t('Add the property name, type, and city first.'), 'warning');
            return;
        }
        draftButton.disabled = true;
        draftButton.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>' + t('Writing');
        try {
            const { data } = await window.axios.post('/properties/description-draft', {
                name: values.propertyName,
                type: values.propertyType,
                city: values.propertyCity,
            });
            setTextareaValue(document.querySelector('#propertyDescription'), data.description);
            showToast(t('Draft added. Edit it to include your exact amenities and viewing details.'));
        } catch (error) {
            showToast(error.response?.data?.message || t('The draft could not be created.'), 'danger');
        } finally {
            draftButton.disabled = false;
            draftButton.innerHTML = '<i class="bi bi-stars me-1"></i>' + t('Generate draft');
        }
    });
}

// Tenant assistant
function appendChat(role, text, mode = '') {
    const messages = document.querySelector('#assistantMessages');
    if (!messages) return;
    const bubble = document.createElement('div');
    bubble.className = `chat-message ${role}`;
    bubble.textContent = text;
    if (mode && role === 'assistant') {
        const small = document.createElement('span');
        small.className = 'chat-mode';
        small.textContent = mode === 'local' ? t('Account assistant') : t('Connected: :mode', { mode });
        bubble.appendChild(small);
    }
    messages.appendChild(bubble);
    messages.scrollTop = messages.scrollHeight;
}

function initAssistant(root = document) {
    const assistantForm = root.querySelector('#assistantForm');
    if (!assistantForm || assistantForm.dataset.ready === 'true') return;
    assistantForm.dataset.ready = 'true';
    assistantForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const input = assistantForm.querySelector('input[name="message"]');
        const button = assistantForm.querySelector('button[type="submit"]');
        const message = input.value.trim();
        if (!message) return;
        appendChat('user', message);
        input.value = '';
        button.disabled = true;
        button.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
        try {
            const { data } = await window.axios.post('/assistant', { message });
            appendChat('assistant', data.answer, data.mode);
        } catch (error) {
            appendChat('assistant', error.response?.data?.message || t('I could not answer just now. Please try again or contact your property manager.'), 'error');
        } finally {
            button.disabled = false;
            button.innerHTML = '<i class="bi bi-send"></i><span class="d-none d-sm-inline ms-1">' + t('Send') + '</span>';
            input.focus();
        }
    });
}

// Browser push subscriptions. The button is shown only when VAPID is configured.
function urlBase64ToUint8Array(base64String) {
    const padding = '='.repeat((4 - base64String.length % 4) % 4);
    const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    const rawData = window.atob(base64);

    return Uint8Array.from([...rawData].map((char) => char.charCodeAt(0)));
}

function initPush(root = document) {
    const pushButton = root.querySelector('#enablePush');
    if (!pushButton || pushButton.dataset.ready === 'true') return;
    pushButton.dataset.ready = 'true';
    pushButton.addEventListener('click', async () => {
        if (!('Notification' in window) || !('PushManager' in window)) {
            showToast(t('This browser does not support push notifications.'), 'warning');
            return;
        }
        try {
            const permission = await Notification.requestPermission();
            if (permission !== 'granted') throw new Error(t('Notification permission was not granted.'));
            const registration = await navigator.serviceWorker.ready;
            const subscription = await registration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: urlBase64ToUint8Array(pushButton.dataset.vapid),
            });
            await window.axios.post('/notifications/subscribe', subscription.toJSON());
            pushButton.disabled = true;
            pushButton.textContent = t('Push notifications enabled');
            showToast(t('Push notifications are enabled on this device.'));
        } catch (error) {
            showToast(error.message || t('Push notifications could not be enabled.'), 'danger');
        }
    });
}

// IndexedDB outbox for forms marked data-offline. Files remain on this device until sent.
const dbPromise = 'indexedDB' in window ? new Promise((resolve, reject) => {
    const request = indexedDB.open('smart-tenant-outbox', 1);
    request.onupgradeneeded = () => request.result.createObjectStore('operations', { keyPath: 'id', autoIncrement: true });
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error);
}) : null;

function dbRequest(request) {
    return new Promise((resolve, reject) => {
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

async function queueOfflineForm(form) {
    if (!dbPromise) {
        showToast(t('Offline storage is unavailable in this browser. Keep this page open and retry online.'), 'warning');
        return;
    }
    const formData = new FormData(form);
    const entries = [];
    for (const [key, value] of formData.entries()) entries.push([key, value]);
    const db = await dbPromise;
    await dbRequest(db.transaction('operations', 'readwrite').objectStore('operations').add({
        url: form.action,
        method: form.method.toUpperCase(),
        entries,
        csrf,
        created: new Date().toISOString(),
    }));
    form.reset();
    showToast(t('Saved to the offline queue. It will send automatically when you reconnect.'), 'success');
    if ('serviceWorker' in navigator && 'SyncManager' in window) {
        const registration = await navigator.serviceWorker.ready;
        await registration.sync.register('smart-tenant-outbox');
    }
}

async function replayOutboxNow() {
    if (!dbPromise || !navigator.onLine) return;
    const db = await dbPromise;
    const operations = await dbRequest(db.transaction('operations', 'readonly').objectStore('operations').getAll());
    for (const operation of operations) {
        const formData = new FormData();
        operation.entries.forEach(([key, value]) => formData.append(key, value));
        try {
            const response = await fetch(operation.url, {
                method: operation.method,
                body: formData,
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                redirect: 'follow',
            });
            if (!response.ok || new URL(response.url).pathname === '/login') throw new Error(t('Server validation needs attention'));
            await dbRequest(db.transaction('operations', 'readwrite').objectStore('operations').delete(operation.id));
        } catch (error) {
            showToast(t('An offline item still needs attention. Open the form to review it.'), 'warning');
            return;
        }
    }
    if (operations.length) {
        showToast(t(':count offline item(s) synchronized.', { count: operations.length }));
        if (operations.some((operation) => operation.url.includes('/repairs'))) window.location.reload();
    }
}

let replayPromise;
function replayOutbox() {
    if (navigator.locks?.request) {
        return navigator.locks.request('smart-tenant-outbox-replay', replayOutboxNow);
    }
    if (replayPromise) return replayPromise;
    replayPromise = replayOutboxNow().finally(() => { replayPromise = null; });

    return replayPromise;
}

// Permission-aware navigation modules with synchronized desktop/mobile state.
const setNavigationGroup = (groupName, expanded) => {
    document.querySelectorAll('[data-nav-module]').forEach((module) => {
        if (module.dataset.navGroup !== groupName) return;
        const toggle = module.querySelector('[data-nav-toggle]');
        const items = module.querySelector('.nav-module-items');
        toggle.setAttribute('aria-expanded', String(expanded));
        items.hidden = !expanded;
    });
};

function setSidebarCollapsed(collapsed) {
    document.body.classList.toggle('sidebar-collapsed', collapsed);
    const button = document.querySelector('#sidebarCollapse');
    if (!button) return;
    button.setAttribute('aria-expanded', String(!collapsed));
    const label = t(collapsed ? 'Expand navigation menu' : 'Collapse navigation menu');
    button.setAttribute('aria-label', label);
    button.title = label;
    button.querySelector('i').className = `bi ${collapsed ? 'bi-layout-sidebar' : 'bi-layout-sidebar-inset'}`;
    try { localStorage.setItem('workspace-sidebar', collapsed ? 'collapsed' : 'expanded'); } catch (error) { /* Non-essential preference. */ }
}

function initWorkspaceChrome() {
    const collapse = document.querySelector('#sidebarCollapse');
    if (collapse) {
        let saved = false;
        try { saved = localStorage.getItem('workspace-sidebar') === 'collapsed'; } catch (error) { /* Storage can be unavailable. */ }
        setSidebarCollapsed(saved);
        collapse.addEventListener('click', () => setSidebarCollapsed(!document.body.classList.contains('sidebar-collapsed')));
    }
    document.querySelectorAll('[data-nav-toggle]').forEach((toggle) => {
        if (toggle.dataset.ready === 'true') return;
        toggle.dataset.ready = 'true';
        const module = toggle.closest('[data-nav-module]');
        const groupName = module.dataset.navGroup;
        if (module.dataset.active !== 'true') {
            try {
                const saved = localStorage.getItem(`smarttenant-nav-${groupName}`);
                if (saved !== null) setNavigationGroup(groupName, saved === 'expanded');
            } catch (error) { /* Storage can be unavailable in private browsing. */ }
        }
        toggle.addEventListener('click', () => {
            if (document.body.classList.contains('sidebar-collapsed') && toggle.closest('#workspaceSidebar')) {
                setSidebarCollapsed(false);
                setNavigationGroup(groupName, true);
                return;
            }
            const expanded = toggle.getAttribute('aria-expanded') !== 'true';
            setNavigationGroup(groupName, expanded);
            try { localStorage.setItem(`smarttenant-nav-${groupName}`, expanded ? 'expanded' : 'collapsed'); } catch (error) { /* Non-essential preference. */ }
        });
    });
}

// Cascading Region → District → Ward → Village selectors.
function initLocationSelectors(root = document) {
    root.querySelectorAll('[data-location-selector]:not([data-selector-ready])').forEach((container) => {
        container.dataset.selectorReady = 'true';
        const levels = ['region', 'district', 'ward', 'village'];
        const selects = levels.map((level) => container.querySelector(`[data-location-level="${level}"]`));
        const status = container.querySelector('[data-location-status]');
        let requestVersion = 0;
        const syncNames = () => {
            selects.forEach((select, index) => {
                const hidden = container.querySelector(`[data-location-name="${levels[index]}"]`);
                hidden.value = select.value ? select.selectedOptions[0]?.textContent || '' : '';
            });
        };
        const placeholder = (level) => t('Select :level', { level: localizedLevel(level) });
        const resetFrom = (index) => {
            for (let position = index; position < selects.length; position += 1) {
                const select = selects[position];
                select.innerHTML = '';
                const option = document.createElement('option');
                option.value = '';
                option.textContent = placeholder(levels[position]);
                select.appendChild(option);
                select.disabled = true;
            }
        };
        const loadChildren = async (index) => {
            const parent = selects[index];
            const child = selects[index + 1];
            if (!child) return;
            const version = ++requestVersion;
            resetFrom(index + 1);
            syncNames();
            if (!parent.value) {
                status.textContent = t('Select a :parent to load its :child options.', { parent: localizedLevel(levels[index]), child: localizedLevel(levels[index + 1]) });
                return;
            }
            status.textContent = t('Loading :level options…', { level: localizedLevel(levels[index + 1]) });
            const url = new URL(container.dataset.endpoint, window.location.origin);
            url.searchParams.set('parent_type', levels[index]);
            url.searchParams.set('parent_id', parent.value);
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                if (!response.ok) throw new Error(t('Location options could not be loaded.'));
                const items = await response.json();
                if (version !== requestVersion) return;
                items.forEach((item) => {
                    const option = document.createElement('option');
                    option.value = item.id;
                    option.textContent = item.name;
                    child.appendChild(option);
                });
                child.disabled = items.length === 0;
                status.textContent = items.length
                    ? t(':count :level options loaded.', { count: items.length, level: localizedLevel(levels[index + 1]) })
                    : t('No active :child options are available for this :parent.', { child: localizedLevel(levels[index + 1]), parent: localizedLevel(levels[index]) });
            } catch (error) {
                if (version !== requestVersion) return;
                status.textContent = t('Location options could not be loaded. Check your connection and try again.');
            }
        };
        selects.forEach((select, index) => select.addEventListener('change', () => index < selects.length - 1 ? loadChildren(index) : syncNames()));
    });
}

// Five-step property setup and repeatable initial units.
function initPropertyWizards(root = document) {
    root.querySelectorAll('[data-property-wizard]:not([data-wizard-ready])').forEach((propertyWizard) => {
        propertyWizard.dataset.wizardReady = 'true';
        let currentStep = 1;
        const panes = [...propertyWizard.querySelectorAll('[data-step]')];
        const labels = [...propertyWizard.querySelectorAll('[data-step-label]')];
        const back = propertyWizard.querySelector('#wizardBack');
        const next = propertyWizard.querySelector('#wizardNext');
        const submit = propertyWizard.querySelector('#wizardSubmit');
        const unitEditor = propertyWizard.querySelector('#unitEditor');
        const unitTemplate = document.querySelector('#unitRowTemplate');
        const showStep = (step) => {
            currentStep = Math.max(1, Math.min(5, step));
            panes.forEach((pane) => pane.classList.toggle('active', Number(pane.dataset.step) === currentStep));
            labels.forEach((label) => {
                const number = Number(label.dataset.stepLabel);
                label.classList.toggle('active', number === currentStep);
                label.classList.toggle('complete', number < currentStep);
            });
            back.disabled = currentStep === 1;
            next.classList.toggle('d-none', currentStep === 5);
            submit.classList.toggle('d-none', currentStep !== 5);
            propertyWizard.querySelector('.modal-body')?.scrollTo({ top: 0, behavior: reducedMotion.matches ? 'auto' : 'smooth' });
        };
        const validStep = () => {
            const fields = [...panes[currentStep - 1].querySelectorAll('input, select, textarea')];
            for (const field of fields) {
                if (!field.checkValidity()) { field.reportValidity(); return false; }
            }
            return true;
        };
        const renumberUnits = () => {
            [...unitEditor.querySelectorAll('[data-unit-row]')].forEach((row, index) => {
                row.querySelectorAll('[data-field]').forEach((field) => {
                    field.name = `units[${index}][${field.dataset.field}]`;
                    field.id = `unit_${index}_${field.dataset.field}`;
                });
                row.querySelector('[data-unit-label]').textContent = index + 1;
            });
        };
        const addUnit = () => {
            const row = unitTemplate.content.cloneNode(true).querySelector('[data-unit-row]');
            row.querySelector('[data-remove-unit]').addEventListener('click', () => {
                destroyEditors(row);
                row.remove();
                renumberUnits();
            });
            unitEditor.appendChild(row);
            renumberUnits();
            initEditors(row);
        };
        propertyWizard.querySelector('#addUnitRow')?.addEventListener('click', addUnit);
        next.addEventListener('click', () => { if (validStep()) showStep(currentStep + 1); });
        back.addEventListener('click', () => showStep(currentStep - 1));
        labels.forEach((label) => {
            label.setAttribute('tabindex', '0');
            const navigate = () => {
                const target = Number(label.dataset.stepLabel);
                if (target <= currentStep || validStep()) showStep(target);
            };
            label.addEventListener('click', navigate);
            label.addEventListener('keydown', (event) => { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); navigate(); } });
        });
        propertyWizard.addEventListener('invalid', (event) => {
            const pane = event.target.closest('[data-step]');
            if (pane) showStep(Number(pane.dataset.step));
        }, true);
        showStep(1);
    });
}

function initTenantTabs(root = document) {
    root.querySelectorAll('#tenantProfileTabs:not([data-tabs-ready])').forEach((tabs) => {
        tabs.dataset.tabsReady = 'true';
        tabs.addEventListener('shown.bs.tab', (event) => {
            const target = event.target.dataset.bsTarget;
            if (target) window.history.replaceState({}, '', `${window.location.pathname}${window.location.search}${target}`);
        });
        const hash = window.location.hash;
        const trigger = [...tabs.querySelectorAll('[data-bs-target]')].find((button) => button.dataset.bsTarget === hash);
        if (trigger) bootstrap.Tab.getOrCreateInstance(trigger).show();
    });
}

function initHeroSlider(root = document) {
    const slider = root.querySelector('[data-property-slider]:not([data-slider-ready])');
    if (!slider) return;
    slider.dataset.sliderReady = 'true';
    const items = [...slider.querySelectorAll('.carousel-item')];
    const carousel = bootstrap.Carousel.getOrCreateInstance(slider, {
        interval: items.length > 1 && !reducedMotion.matches ? 6500 : false,
        ride: items.length > 1 && !reducedMotion.matches ? 'carousel' : false,
        pause: 'hover',
        touch: true,
    });
    const updateCaption = (index) => {
        const item = items[index];
        const name = document.querySelector('#sliderPropertyName');
        const meta = document.querySelector('#sliderPropertyMeta');
        const position = document.querySelector('#sliderPosition');
        if (name) name.textContent = item.dataset.propertyName;
        if (meta) meta.textContent = item.dataset.propertyMeta;
        if (position) position.textContent = index + 1;
    };
    slider.addEventListener('slid.bs.carousel', (event) => updateCaption(event.to));
    document.addEventListener('visibilitychange', () => {
        if (items.length < 2 || reducedMotion.matches) return;
        if (document.hidden) carousel.pause();
        else carousel.cycle();
    });
}

function initFieldHelpers(root = document) {
    const tenantUnit = root.querySelector('#tenantUnit');
    if (tenantUnit && tenantUnit.dataset.ready !== 'true') {
        tenantUnit.dataset.ready = 'true';
        tenantUnit.addEventListener('change', (event) => {
            const option = event.target.selectedOptions[0];
            if (!option?.value) return;
            document.querySelector('#tenantRent').value = option.dataset.rent || '';
            document.querySelector('#tenantDeposit').value = option.dataset.deposit || '';
        });
    }
    const diaryUser = root.querySelector('#diaryUser');
    if (diaryUser && diaryUser.dataset.ready !== 'true') {
        diaryUser.dataset.ready = 'true';
        diaryUser.addEventListener('change', (event) => {
            const option = event.target.selectedOptions[0];
            if (option?.value) document.querySelector('#diaryContactName').value = option.dataset.name || '';
        });
    }
    const thread = root.querySelector('#messageThread');
    if (thread) thread.scrollTop = thread.scrollHeight;
    const fields = ['invoiceSubtotal', 'invoiceTax', 'invoiceLateFee'].map((id) => root.querySelector(`#${id}`)).filter(Boolean);
    if (fields.length === 3 && fields[0].dataset.ready !== 'true') {
        const update = () => {
            document.querySelector('#invoiceTotal').textContent = fields.reduce((sum, field) => sum + (parseFloat(field.value) || 0), 0).toFixed(2);
        };
        fields.forEach((field) => { field.dataset.ready = 'true'; field.addEventListener('input', update); });
        update();
    }
}

function initMapFeatures(root = document) {
    if (!root.querySelector('[data-use-current-location], [data-open-map], #propertyDistanceForm')) return;
    import('./maps').then(({ initCurrentLocation, initMaps }) => {
        initCurrentLocation(root);
        initMaps(root);
    }).catch(() => {
        if (root.querySelector('[data-open-map]')) {
            showToast(t('The interactive map could not be loaded. Use OpenStreetMap instead.'), 'warning');
        }
    });
}

function initPage(root = document) {
    initEditors(root);
    initDraftWriter(root);
    initAssistant(root);
    initPush(root);
    initLocationSelectors(root);
    initPropertyWizards(root);
    initTenantTabs(root);
    initHeroSlider(root);
    initMapFeatures(root);
    initFieldHelpers(root);
}

// Content-only workspace navigation. The sidebar, topbar, and menu state stay mounted.
const progress = document.querySelector('#pageProgress');
const setProgress = (active) => {
    progress?.classList.toggle('active', active);
    progress?.setAttribute('aria-hidden', String(!active));
    const status = document.querySelector('#navigationStatus');
    if (status) status.textContent = active ? t('Loading page…') : '';
};
let navigationController;

function updateNavigationState(nextDocument) {
    ['#workspaceSidebar', '#mobileMenu'].forEach((selector) => {
        const current = document.querySelector(selector);
        const next = nextDocument.querySelector(selector);
        if (!current || !next) return;
        const currentLinks = [...current.querySelectorAll('.sidebar-link')];
        const nextLinks = [...next.querySelectorAll('.sidebar-link')];
        currentLinks.forEach((link, index) => {
            const nextLink = nextLinks[index];
            if (!nextLink) return;
            const active = nextLink.classList.contains('active');
            link.classList.toggle('active', active);
            if (active) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        });
        current.querySelectorAll('[data-nav-module]').forEach((module, index) => {
            const nextModule = next.querySelectorAll('[data-nav-module]')[index];
            if (!nextModule) return;
            const active = nextModule.dataset.active === 'true';
            module.dataset.active = String(active);
            module.classList.toggle('active', active);
            if (active) setNavigationGroup(module.dataset.navGroup, true);
        });
    });
    const currentMobile = [...document.querySelectorAll('.mobile-bottom-nav a')];
    const nextMobile = [...nextDocument.querySelectorAll('.mobile-bottom-nav a')];
    currentMobile.forEach((link, index) => link.classList.toggle('active', nextMobile[index]?.classList.contains('active')));
}

function executePageScripts(nextDocument) {
    const container = document.querySelector('#workspace-scripts');
    if (!container) return;
    container.innerHTML = '';
    nextDocument.querySelectorAll('#workspace-scripts script').forEach((oldScript) => {
        const script = document.createElement('script');
        [...oldScript.attributes].forEach((attribute) => script.setAttribute(attribute.name, attribute.value));
        script.textContent = oldScript.textContent;
        container.appendChild(script);
    });
}

function teardownPage() {
    const main = document.querySelector('#main-content');
    const modals = document.querySelector('#workspace-modals');
    if (main) destroyEditors(main);
    if (modals) destroyEditors(modals);
    document.querySelectorAll('#workspace-modals .modal').forEach((modal) => bootstrap.Modal.getInstance(modal)?.dispose());
    document.querySelectorAll('.modal-backdrop').forEach((backdrop) => backdrop.remove());
    document.body.classList.remove('modal-open');
    document.body.style.removeProperty('overflow');
    document.body.style.removeProperty('padding-right');
}

async function loadWorkspace(url, pushHistory = true) {
    if (!document.body.classList.contains('app-body')) return;
    navigationController?.abort();
    const controller = new AbortController();
    navigationController = controller;
    setProgress(true);
    try {
        const response = await fetch(url, {
            headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest', 'X-Workspace-Navigation': '1' },
            credentials: 'same-origin',
            signal: controller.signal,
        });
        if (!response.ok) throw new Error('Page request failed');
        if (!response.headers.get('content-type')?.includes('text/html')) {
            window.location.assign(response.url || url);
            return;
        }
        const html = await response.text();
        const nextDocument = new DOMParser().parseFromString(html, 'text/html');
        const nextMain = nextDocument.querySelector('#main-content');
        const currentMain = document.querySelector('#main-content');
        if (!nextMain || !currentMain) {
            window.location.assign(response.url || url);
            return;
        }
        teardownPage();
        const importedMain = document.importNode(nextMain, true);
        currentMain.replaceWith(importedMain);
        const nextModals = nextDocument.querySelector('#workspace-modals');
        const currentModals = document.querySelector('#workspace-modals');
        if (nextModals && currentModals) currentModals.innerHTML = nextModals.innerHTML;
        document.title = nextDocument.title;
        const heading = nextDocument.querySelector('.page-heading h1');
        if (heading) document.querySelector('.page-heading h1').textContent = heading.textContent;
        const context = nextDocument.querySelector('.topbar-context');
        if (context) document.querySelector('.topbar-context').textContent = context.textContent;
        updateNavigationState(nextDocument);
        executePageScripts(nextDocument);
        if (pushHistory) window.history.pushState({}, '', response.url || url);
        else if (response.url && response.url !== window.location.href) window.history.replaceState({}, '', response.url);
        initPage();
        consumeFeedback(importedMain);
        window.scrollTo({ top: 0, behavior: 'auto' });
        importedMain.focus({ preventScroll: true });
    } catch (error) {
        if (error.name === 'AbortError') return;
        // A failed partial request must never make an otherwise valid route unusable.
        // Full navigation also exposes the real server response instead of hiding it
        // behind a generic toast (for example, a pending migration or expired session).
        window.location.assign(url);
    } finally {
        if (navigationController === controller) setProgress(false);
    }
}

function shouldUseWorkspaceNavigation(link, event) {
    if (!document.body.classList.contains('app-body') || event.defaultPrevented || event.button !== 0) return false;
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return false;
    if (link.target || link.hasAttribute('download') || link.dataset.bsToggle || link.hasAttribute('data-full-navigation')) return false;
    const url = new URL(link.href, window.location.href);
    if (url.origin !== window.location.origin || !['http:', 'https:'].includes(url.protocol)) return false;
    if (/\/(download|receipt|export|pdf)(\/|$)/.test(url.pathname) || url.pathname.startsWith('/media/')) return false;
    if (/\/(maintainers|applications)\/\d+\/documents\//.test(url.pathname)) return false;
    if (url.pathname === window.location.pathname && url.search === window.location.search && url.hash) return false;

    return true;
}

document.addEventListener('click', (event) => {
    const link = event.target.closest('a[href]');
    if (!link || !shouldUseWorkspaceNavigation(link, event)) return;
    event.preventDefault();
    const drawer = link.closest('.offcanvas');
    if (drawer) bootstrap.Offcanvas.getInstance(drawer)?.hide();
    loadWorkspace(link.href);
});

window.addEventListener('popstate', () => {
    if (document.body.classList.contains('app-body')) loadWorkspace(window.location.href, false);
});

// SweetAlert confirmation, offline queueing, and navigation-aware form submission.
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) return;
    if (!syncEditors(form)) {
        event.preventDefault();
        event.stopImmediatePropagation();
        return;
    }
    if (form.dataset.confirm && form.dataset.confirmed !== 'true') {
        event.preventDefault();
        event.stopImmediatePropagation();
        if (form.dataset.confirming === 'true') return;
        form.dataset.confirming = 'true';
        const submitter = event.submitter;
        confirmAction(form.dataset.confirm).then((confirmed) => {
            delete form.dataset.confirming;
            if (!confirmed) return;
            form.dataset.confirmed = 'true';
            if (submitter?.isConnected) form.requestSubmit(submitter);
            else form.requestSubmit();
            delete form.dataset.confirmed;
        });
    }
}, true);

document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (event.defaultPrevented) return;
    // CKEditor updates its source element at the form target phase; synchronize once
    // more here so fields configured for plain text keep that format on submission.
    if (!syncEditors(form)) {
        event.preventDefault();
        event.stopImmediatePropagation();
        return;
    }
    if (!form.matches('form[data-offline]') || navigator.onLine) return;
    event.preventDefault();
    await queueOfflineForm(form);
});

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (event.defaultPrevented || !document.body.classList.contains('app-body')) return;
    if (form.method.toLowerCase() === 'get' && !form.hasAttribute('data-full-navigation')) {
        event.preventDefault();
        const url = new URL(form.action, window.location.href);
        const data = new FormData(form);
        url.search = '';
        for (const [key, value] of data.entries()) {
            if (typeof value === 'string' && value !== '') url.searchParams.append(key, value);
        }
        loadWorkspace(url.href);
        return;
    }
    setProgress(true);
});

// Close the public navigation drawer after following one of its links.
document.querySelectorAll('#publicMenu a').forEach((link) => {
    link.addEventListener('click', () => {
        const drawer = document.querySelector('#publicMenu');
        if (drawer) bootstrap.Offcanvas.getOrCreateInstance(drawer).hide();
    });
});
window.addEventListener('beforeunload', () => {
    if (document.body.classList.contains('app-body')) setProgress(true);
});
window.addEventListener('load', () => setProgress(false));

initWorkspaceChrome();
initPage();
consumeFeedback();
