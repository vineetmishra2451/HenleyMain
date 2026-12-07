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

    const handleDecode = (decodedText) => {
        const now = Date.now();
        if (decodedText === lastCode && now - lastAt < 2500) {
            return;
        }
        lastCode = decodedText;
        lastAt = now;
        playBeep();
        onScanCallback(decodedText);
    };

    const makeConfig = () => ({
        fps: 10,
        aspectRatio: 1.0,
        qrbox: (viewfinderWidth, viewfinderHeight) => {
            const minEdge = Math.min(viewfinderWidth || 280, viewfinderHeight || 280);
            const size = Math.max(160, Math.min(280, Math.floor(minEdge * 0.72)));
            return { width: size, height: size };
        },
    });

    const enforceVideoVisibility = () => {
        const container = document.getElementById(elementId);
        if (!container) return;
        const video = container.querySelector('video');
        if (video) {
            video.setAttribute('playsinline', 'true');
            video.setAttribute('webkit-playsinline', 'true');
            video.muted = true;
            video.style.width = '100%';
            video.style.minHeight = '260px';
            video.style.objectFit = 'cover';
            video.style.display = 'block';
        }
    };

    return {
        async start() {
            if (running) return;
            const el = document.getElementById(elementId);
            if (!el) {
                throw new Error('Scanner viewport element not found.');
            }
            el.innerHTML = '';
            scanner = new Html5Qrcode(elementId);
            running = true;

            const config = makeConfig();
            try {
                await scanner.start({ facingMode: 'environment' }, config, handleDecode, () => {});
            } catch (primaryErr) {
                // Fallback for laptops/devices where "environment" constraint isn't available
                const cameras = await Html5Qrcode.getCameras();
                if (!cameras || cameras.length === 0) {
                    running = false;
                    scanner = null;
                    throw primaryErr;
                }
                const preferred = cameras.find((c) => /back|rear|environment/i.test(c.label || '')) || cameras[0];
                await scanner.start(preferred.id, config, handleDecode, () => {});
            }

            setTimeout(enforceVideoVisibility, 100);
            setTimeout(enforceVideoVisibility, 400);
        },
        async scanImageFile(file) {
            const tempId = elementId + '-file-tmp';
            let tmp = document.getElementById(tempId);
            if (!tmp) {
                tmp = document.createElement('div');
                tmp.id = tempId;
                tmp.style.display = 'none';
                document.body.appendChild(tmp);
            }
            const fileScanner = new Html5Qrcode(tempId);
            try {
                const decoded = await fileScanner.scanFile(file, false);
                playBeep();
                onScanCallback(decoded);
            } finally {
                try {
                    fileScanner.clear();
                } catch (_) {}
            }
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
