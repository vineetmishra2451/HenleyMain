import QRCode from 'qrcode';
import { Html5Qrcode } from 'html5-qrcode';

async function renderQrContainers(root = document) {
    const nodes = root.querySelectorAll('[data-henley-qr]');
    for (const el of nodes) {
        const value = el.getAttribute('data-henley-qr');
        if (!value || el.getAttribute('data-qr-rendered') === value) {
            continue;
        }
        try {
            const svg = await QRCode.toString(value, {
                type: 'svg',
                margin: 1,
                errorCorrectionLevel: 'M',
                color: {
                    dark: '#111827',
                    light: '#FFFFFF',
                },
            });
            el.innerHTML = svg;
            const svgEl = el.querySelector('svg');
            if (svgEl) {
                svgEl.style.width = '100%';
                svgEl.style.height = '100%';
                svgEl.style.display = 'block';
            }
            el.setAttribute('data-qr-rendered', value);
        } catch (err) {
            console.error('Henley QR render error:', err);
        }
    }
}

function playBeep() {
    try {
        const AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (!AudioCtx) return;
        const ctx = new AudioCtx();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = 'sine';
        osc.frequency.setValueAtTime(1040, ctx.currentTime);
        gain.gain.setValueAtTime(0.12, ctx.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.12);
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start();
        osc.stop(ctx.currentTime + 0.13);
        if (navigator.vibrate) {
            navigator.vibrate(40);
        }
    } catch (_) {
        // Ignore audio errors on restricted devices
    }
}

function createScanner(elementId, onScanCallback) {
    let scanner = null;
    let running = false;
    let lastCode = '';
    let lastAt = 0;

    return {
        async start() {
            if (running) return;
            scanner = new Html5Qrcode(elementId);
            running = true;
            await scanner.start(
                { facingMode: 'environment' },
                { fps: 10, qrbox: { width: 230, height: 230 } },
                (decodedText) => {
                    const now = Date.now();
                    if (decodedText === lastCode && now - lastAt < 2500) {
                        return;
                    }
                    lastCode = decodedText;
                    lastAt = now;
                    playBeep();
                    onScanCallback(decodedText);
                },
                () => {}
            );
        },
        async stop() {
            if (!scanner || !running) return;
            try {
                await scanner.stop();
                await scanner.clear();
            } catch (_) {
                // Ignore cleanup error
            } finally {
                running = false;
                scanner = null;
            }
        },
        isRunning() {
            return running;
        },
    };
}

window.HenleyUnitQr = {
    renderAll: renderQrContainers,
    createScanner,
    playBeep,
};

document.addEventListener('DOMContentLoaded', () => renderQrContainers());
document.addEventListener('livewire:navigated', () => renderQrContainers());
