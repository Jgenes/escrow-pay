import qrcode from 'qrcode-generator';

/**
 * Contract share sheet.
 *
 * Clicking "Share the contract link" creates (or reuses) the revocable
 * read-only share link on the server, then automatically fills every
 * channel: WhatsApp, SMS, Email, QR code and Copy link. The link is also
 * copied to the clipboard right away.
 */

function xsrfToken() {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

function init() {
    const root = document.getElementById('contract-share-root');
    const trigger = document.getElementById('share-contract-btn');
    const createForm = document.getElementById('share-create-form');
    const revokeForm = document.getElementById('share-revoke-form');
    if (!root || !trigger) return;

    const els = {
        input: root.querySelector('#share-link-input'),
        copy: root.querySelector('#share-copy-btn'),
        status: root.querySelector('#share-status'),
        whatsapp: root.querySelector('#share-whatsapp'),
        sms: root.querySelector('#share-sms'),
        email: root.querySelector('#share-email'),
        qrBtn: root.querySelector('#share-qr-btn'),
        qrPanel: root.querySelector('#share-qr-panel'),
        qrCode: root.querySelector('#share-qr-code'),
        preview: root.querySelector('#share-message-preview'),
        close: root.querySelector('[data-share-close]'),
    };

    let shareUrl = root.dataset.shareUrl || '';
    let qrRenderedFor = '';

    function message() {
        return `${root.dataset.message} ${shareUrl}`;
    }

    function populate() {
        els.input.value = shareUrl;
        const msg = message();
        els.whatsapp.href = 'https://wa.me/?text=' + encodeURIComponent(msg);
        els.sms.href = 'sms:?body=' + encodeURIComponent(msg);
        els.email.href =
            'mailto:?subject=' +
            encodeURIComponent('Airlipa contract: ' + root.dataset.title) +
            '&body=' +
            encodeURIComponent(msg);
        els.preview.textContent = msg;
        renderQr();
    }

    function renderQr() {
        if (!shareUrl || qrRenderedFor === shareUrl) return;
        const qr = qrcode(0, 'M');
        qr.addData(shareUrl);
        qr.make();
        els.qrCode.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 2, scalable: true });
        qrRenderedFor = shareUrl;
    }

    async function ensureShare() {
        const response = await fetch(root.dataset.storeUrl, {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                Accept: 'application/json',
                'X-XSRF-TOKEN': xsrfToken(),
            },
        });
        const payload = await response.json().catch(() => ({}));
        if (!response.ok || !payload.data || !payload.data.share_url) {
            throw new Error(payload.message || 'Could not create the share link. Please try again.');
        }
        shareUrl = payload.data.share_url;
        root.dataset.shareUrl = shareUrl;
    }

    async function copyLink() {
        try {
            await navigator.clipboard.writeText(shareUrl);
            els.status.textContent = 'Link copied to your clipboard.';
        } catch {
            els.input.focus();
            els.input.select();
            els.status.textContent = 'Press Ctrl+C to copy the highlighted link.';
        }
    }

    async function open() {
        root.hidden = false;
        els.status.textContent = shareUrl ? '' : 'Creating your share link...';
        if (!shareUrl) {
            try {
                await ensureShare();
            } catch (error) {
                els.status.textContent = error.message;
                return;
            }
        }
        populate();
        await copyLink();
    }

    function close() {
        root.hidden = true;
    }

    function onShareReady(event) {
        event.preventDefault();
        open();
    }

    if (createForm) {
        createForm.addEventListener('submit', onShareReady);
    } else {
        trigger.addEventListener('click', onShareReady);
    }

    els.close.addEventListener('click', close);
    root.addEventListener('click', (event) => {
        if (event.target === root) close();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !root.hidden) close();
    });

    els.copy.addEventListener('click', () => {
        if (shareUrl) copyLink();
    });

    [els.whatsapp, els.sms, els.email].forEach((channel) => {
        channel.addEventListener('click', (event) => {
            if (!shareUrl) event.preventDefault();
        });
    });

    els.qrBtn.addEventListener('click', () => {
        els.qrPanel.hidden = !els.qrPanel.hidden;
        if (!els.qrPanel.hidden) renderQr();
    });

    if (revokeForm) {
        revokeForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            const response = await fetch(root.dataset.revokeUrl, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': xsrfToken(),
                },
            });
            const payload = await response.json().catch(() => ({}));
            if (response.ok) {
                shareUrl = '';
                root.dataset.shareUrl = '';
                qrRenderedFor = '';
                els.input.value = '';
                els.preview.textContent = '';
                els.qrCode.innerHTML = '';
                els.qrPanel.hidden = true;
                els.whatsapp.href = '#';
                els.sms.href = '#';
                els.email.href = '#';
                els.status.textContent =
                    'Link revoked. Click "Share the contract link" to create a new one.';
            } else {
                els.status.textContent = payload.message || 'Could not revoke the link.';
            }
        });
    }

    // A no-JS form post lands back here with the fresh link: open the sheet.
    if (root.dataset.autoOpen === '1') {
        open();
    }
}

init();
