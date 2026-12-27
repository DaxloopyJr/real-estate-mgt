import Swal from 'sweetalert2';

let editorLibrary;
const loadEditorLibrary = () => {
    editorLibrary ||= import('./editor');

    return editorLibrary;
};

export const t = (key, replacements = {}) => {
    let value = window.SmartTenantTranslations?.[key] || key;
    Object.entries(replacements).forEach(([name, replacement]) => {
        value = value.replaceAll(`:${name}`, String(replacement));
    });

    return value;
};

const toast = Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 4800,
    timerProgressBar: true,
    customClass: { popup: 'app-swal-toast' },
});

export function showToast(message, type = 'success') {
    const icon = ['success', 'error', 'warning', 'info', 'question'].includes(type)
        ? type
        : (type === 'danger' ? 'error' : 'info');
    toast.fire({ icon, title: String(message) });
}

export function showActionErrors(errors) {
    const messages = Array.isArray(errors) ? errors.filter(Boolean) : [errors];
    if (!messages.length) return;
    Swal.fire({
        icon: 'error',
        title: t('Please check your entry.'),
        text: messages.join('\n'),
        confirmButtonText: t('Close'),
        customClass: { popup: 'app-swal', confirmButton: 'btn btn-primary' },
        buttonsStyling: false,
    });
}

export function consumeFeedback(root = document) {
    const workspace = document.body.classList.contains('app-body');
    let success = null;
    let errors = [];
    if (workspace) {
        const feedback = root.querySelector?.('#workspaceFeedback') || document.querySelector('#workspaceFeedback');
        success = feedback?.dataset.success || null;
        try { errors = JSON.parse(feedback?.dataset.errors || '[]'); } catch (error) { errors = []; }
        if (feedback) {
            feedback.dataset.success = '';
            feedback.dataset.errors = '[]';
        }
    } else {
        success = window.AppFeedback?.success || null;
        errors = window.AppFeedback?.errors || [];
        window.AppFeedback = null;
    }
    if (success) showToast(success, 'success');
    if (errors.length) showActionErrors(errors);
}

export async function confirmAction(message) {
    const result = await Swal.fire({
        icon: 'warning',
        title: t('Confirm action'),
        text: message,
        showCancelButton: true,
        confirmButtonText: t('Continue'),
        cancelButtonText: t('Cancel'),
        reverseButtons: true,
        focusCancel: true,
        customClass: {
            popup: 'app-swal',
            confirmButton: 'btn btn-primary',
            cancelButton: 'btn btn-outline-secondary',
            actions: 'app-swal-actions',
        },
        buttonsStyling: false,
    });

    return result.isConfirmed;
}

const editors = new WeakMap();
let editorWarningShown = false;

const plainText = (html) => {
    const parsed = new DOMParser().parseFromString(html, 'text/html');
    parsed.querySelectorAll('br').forEach((element) => element.replaceWith('\n'));
    parsed.querySelectorAll('p,li,h1,h2,h3,h4,h5,h6,blockquote,tr').forEach((element) => element.append('\n'));

    return (parsed.body.textContent || '').replace(/\n{3,}/g, '\n\n').trim();
};

const toEditorHtml = (value) => String(value ?? '').split(/\r?\n/).map((line) => {
    const container = document.createElement('div');
    container.textContent = line;

    return container.innerHTML;
}).join('<br>');

const shouldUsePlainText = (textarea) => {
    const name = textarea.name || '';

    return textarea.dataset.editorOutput === 'plain'
        || name === 'footer_links'
        || name.startsWith('rooms[')
        || name.endsWith('[notes]')
        || ['notes', 'excerpt', 'excerpt_sw'].includes(name);
};

export function syncEditors(form) {
    let valid = true;
    form.querySelectorAll('textarea').forEach((textarea) => {
        const editor = editors.get(textarea);
        if (!editor) return;
        const data = editor.getData();
        textarea.value = shouldUsePlainText(textarea) ? plainText(data) : data;
        if (textarea.dataset.editorRequired === 'true' && !plainText(data)) {
            valid = false;
            editor.ui.view.editable.element.focus();
        }
    });
    if (!valid) showToast(t('Please check your entry.'), 'warning');

    return valid;
}

export function setTextareaValue(textarea, value) {
    const editor = editors.get(textarea);
    if (editor) editor.setData(shouldUsePlainText(textarea) ? toEditorHtml(value) : value);
    else textarea.value = value;
}

export function initEditors(root = document) {
    root.querySelectorAll('textarea:not([data-ckeditor-ready])').forEach(async (textarea) => {
        if (!textarea.closest('form')) return;
        textarea.dataset.ckeditorReady = 'true';
        textarea.dataset.editorRequired = textarea.required ? 'true' : 'false';
        textarea.required = false;
        const initialValue = textarea.value;
        if (shouldUsePlainText(textarea)) textarea.value = toEditorHtml(initialValue);
        try {
            const { createEditor } = await loadEditorLibrary();
            if (!textarea.isConnected) return;
            const editor = await createEditor(textarea);
            editors.set(textarea, editor);
            textarea.closest('form')?.addEventListener('reset', () => setTextareaValue(textarea, textarea.defaultValue || ''));
        } catch (error) {
            textarea.value = initialValue;
            textarea.removeAttribute('data-ckeditor-ready');
            textarea.required = textarea.dataset.editorRequired === 'true';
            textarea.classList.remove('ck-hidden');
            textarea.style.removeProperty('display');
            if (!editorWarningShown) {
                editorWarningShown = true;
                showToast(t('The rich-text editor could not be loaded. Plain-text entry is still available.'), 'warning');
            }
        }
    });
}

export function destroyEditors(root = document) {
    root.querySelectorAll('textarea[data-ckeditor-ready]').forEach((textarea) => {
        const editor = editors.get(textarea);
        if (editor) {
            editor.destroy().catch(() => {});
            editors.delete(textarea);
        }
    });
}
