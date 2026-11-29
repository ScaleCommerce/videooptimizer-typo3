/**
 * VideoOptimizer backend module:
 *  - confirmation dialogs (TYPO3 Modal) for forms carrying data-vo-confirm="<text>"
 *  - reload the video list every 10 s while videos are encoding, but never while the
 *    editor is working (focused/edited form field, open <details>).
 */
import Modal from '@typo3/backend/modal.js';
import { SeverityEnum } from '@typo3/backend/enum/severity.js';
import { confirmButtons, confirmDialog, refreshList } from '@scalecommerce/videooptimizer/upload-core.js';

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.dataset.voConfirm) {
        return;
    }
    event.preventDefault();

    const dialog = confirmDialog(form);
    const modal = Modal.confirm(
        dialog.title,
        dialog.content,
        dialog.danger ? SeverityEnum.error : SeverityEnum.warning,
        confirmButtons(dialog, () => modal, () => {
            // form.submit() does not re-trigger the submit event, so there is no confirm loop.
            form.submit();
        })
    );
});

/**
 * DocHeader buttons (data-vo-toggle="<panel id>") show and hide a panel of the page, e.g. the create form.
 */
const toggles = Array.from(document.querySelectorAll('[data-vo-toggle]'));
const syncToggles = () => {
  toggles.forEach((toggle) => {
    const panel = document.getElementById(toggle.dataset.voToggle);
    if (panel) {
      toggle.setAttribute('aria-expanded', String(!panel.hidden));
    }
  });
};
syncToggles();
toggles.forEach((toggle) => {
  toggle.addEventListener('click', () => {
    const panel = document.getElementById(toggle.dataset.voToggle);
    if (!panel) {
      return;
    }
    panel.hidden = !panel.hidden;
    syncToggles();
    if (!panel.hidden) {
      panel.scrollIntoView({ block: 'nearest' });
      panel.querySelector('input:not([type="hidden"]), select, textarea')?.focus();
    }
  });
});

const refreshRoot = document.querySelector('[data-vo-auto-refresh]');
if (refreshRoot !== null && refreshRoot.dataset.voAutoRefresh) {
    let dirty = false;
    const markDirty = (event) => {
        const target = event.target;
        if (target instanceof Element && target.closest('form')) {
            dirty = true;
        }
    };
    document.addEventListener('input', markDirty);
    document.addEventListener('change', markDirty);

    const busy = () => {
        const active = document.activeElement;
        if (active && active !== document.body && /^(INPUT|TEXTAREA|SELECT)$/.test(active.tagName)) {
            return true;
        }
        return dirty || document.querySelector('details[open]') !== null;
    };

    // Ask for each encoding video individually instead of reloading (and re-reading) the whole list;
    // refresh the list once one of them has finished (or failed).
    const finished = async () => {
        const rows = Array.from(document.querySelectorAll('[data-vo-processing]'));
        for (const row of rows) {
            try {
                const url = new URL(refreshRoot.dataset.voAutoRefresh, window.location.href);
                url.searchParams.set('uuid', row.dataset.voProcessing);
                const response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
                const video = response.ok ? await response.json() : null;
                if (video && video.status && video.status !== 'processing') {
                    return true;
                }
            } catch (e) {
                // network blip: try again on the next tick
            }
        }
        return false;
    };

    const tick = async () => {
        // Nothing encoding (e.g. everything is ready): no requests at all.
        if (!document.hidden && !busy() && document.querySelector('[data-vo-processing]') !== null && await finished()) {
            try {
                await refreshList(window.location.href, document);
            } catch (e) {
                // keep the old list; the next tick tries again
            }
        }
        window.setTimeout(tick, 10000);
    };

    window.setTimeout(tick, 10000);
}
