

document.addEventListener('DOMContentLoaded', () => {

    
    const clockEl = document.getElementById('live-clock');
    if (clockEl) {
        const loginTs = clockEl.dataset.login ? parseInt(clockEl.dataset.login, 10) : null;
        const pad = (n) => n.toString().padStart(2, '0');
        const formatElapsed = (secs) => {
            const h = Math.floor(secs / 3600);
            const m = Math.floor((secs % 3600) / 60);
            const s = secs % 60;
            return `${pad(h)}:${pad(m)}:${pad(s)}`;
        };
        const tick = () => {
            if (loginTs) {
                const nowSecs = Math.floor(Date.now() / 1000);
                const elapsed = Math.max(0, nowSecs - loginTs);
                clockEl.textContent = formatElapsed(elapsed);
            } else {
                const now = new Date();
                clockEl.textContent = now.toLocaleTimeString('en-KE', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
            }
        };
        tick();
        setInterval(tick, 1000);
    }

    
    const toggleBtn = document.getElementById('sidebarToggle');
    if (toggleBtn) {
        if (localStorage.getItem('sidebarCollapsed') === '1') {
            document.body.classList.add('sidebar-collapsed');
        }
        toggleBtn.addEventListener('click', () => {
            if (window.innerWidth <= 768) {
                document.body.classList.toggle('sidebar-open');
            } else {
                document.body.classList.toggle('sidebar-collapsed');
                localStorage.setItem('sidebarCollapsed',
                    document.body.classList.contains('sidebar-collapsed') ? '1' : '0');
            }
        });
    }

    
    document.querySelectorAll('.alert-dismissible').forEach(el => {
        setTimeout(() => {
            const bsAlert = bootstrap.Alert.getOrCreateInstance(el);
            if (bsAlert) bsAlert.close();
        }, 5000);
    });

    
    document.querySelectorAll('input[name="plate_number"]').forEach(el => {
        el.addEventListener('input', () => { el.value = el.value.toUpperCase(); });
    });

    
    document.querySelectorAll('[data-confirm]').forEach(el => {
        el.addEventListener('click', e => {
            if (!confirm(el.dataset.confirm)) e.preventDefault();
        });
    });

    
    const qrContainer = document.getElementById('qr-code-container');
    if (qrContainer) {
        const ticketData = qrContainer.dataset.ticket;
        if (ticketData && typeof QRCode !== 'undefined') {
            QRCode.toCanvas(document.getElementById('qr-canvas'), ticketData, {
                width: 180,
                margin: 2,
                color: { dark: '#0f172a', light: '#ffffff' }
            });
        }
    }

    
    updateDuration();
    setInterval(updateDuration, 60000);

    
    document.querySelectorAll('.slot-card.selectable').forEach(card => {
        const radio = card.querySelector('input[type="radio"]');
        if (radio && radio.checked) card.classList.add('selected');
        card.addEventListener('click', () => {
            if (!radio || radio.disabled) return;
            document.querySelectorAll('.slot-card.selectable').forEach(c => c.classList.remove('selected'));
            radio.checked = true;
            card.classList.add('selected');
        });
    });

    
    const vehicleTypeSelect = document.getElementById('vehicle_type');
    if (vehicleTypeSelect) {
        const filterSlots = () => {
            const type = vehicleTypeSelect.value;
            let firstVisible = null;
            document.querySelectorAll('.slot-card.selectable').forEach(card => {
                const match = card.dataset.type === type;
                card.style.display = match ? '' : 'none';
                if (match && !firstVisible) firstVisible = card;
                if (!match) {
                    card.classList.remove('selected');
                    const radio = card.querySelector('input[type="radio"]');
                    if (radio) radio.checked = false;
                }
            });
            updateRateInfo();
        };
        vehicleTypeSelect.addEventListener('change', filterSlots);
        filterSlots();
    }

    
    document.querySelectorAll('.payment-option').forEach(opt => {
        opt.addEventListener('click', () => {
            const radio = opt.querySelector('input[type="radio"]');
            if (!radio) return;
            document.querySelectorAll('.payment-option').forEach(o => o.classList.remove('selected'));
            radio.checked = true;
            opt.classList.add('selected');
        });
    });

    
    updateEstimate();
    setInterval(updateEstimate, 15000);
});

function updateDuration() {
    document.querySelectorAll('[data-checkin]').forEach(el => {
        const checkin = new Date(el.dataset.checkin.replace(' ', 'T'));
        const now     = new Date();
        const mins    = Math.floor((now - checkin) / 60000);
        const h = Math.floor(mins / 60);
        const m = mins % 60;
        el.textContent = h > 0 ? `${h}h ${m}m` : `${m}m`;
    });
}


function calcEstimate(checkin, ratePerHour, minCharge, grace) {
    const inTime = new Date(checkin.replace(' ', 'T'));
    const mins = Math.floor((Date.now() - inTime) / 60000);
    if (mins <= grace) return { minutes: mins, amount: 0 };
    const billable = mins - grace;
    const hours = Math.ceil(billable / 60);
    const amount = Math.max(hours * ratePerHour, minCharge);
    return { minutes: mins, amount: amount };
}

function updateEstimate() {
    const box = document.getElementById('fee-estimate');
    if (!box) return;
    const { checkin, rate, min, grace } = box.dataset;
    const result = calcEstimate(checkin, parseFloat(rate), parseFloat(min), parseInt(grace, 10));
    const durEl = document.getElementById('estimate-duration');
    const amtEl = document.getElementById('estimate-amount');
    if (durEl) {
        const h = Math.floor(result.minutes / 60);
        const m = result.minutes % 60;
        durEl.textContent = (h > 0 ? h + 'h ' : '') + m + 'm';
    }
    if (amtEl) amtEl.textContent = 'KSh ' + result.amount.toLocaleString('en-KE', { minimumFractionDigits: 2 });
}

function updateRateInfo() {
    const select = document.getElementById('vehicle_type');
    const box = document.getElementById('rate-info');
    if (!select || !box || typeof RATES === 'undefined') return;
    const r = RATES[select.value];
    if (!r) { box.innerHTML = ''; return; }
    box.innerHTML = `Rate: <strong>KSh ${parseFloat(r.rate_per_hour).toLocaleString()}</strong>/hr &middot; `
        + `Minimum charge: <strong>KSh ${parseFloat(r.minimum_charge).toLocaleString()}</strong> &middot; `
        + `Free grace period: <strong>${r.grace_period_minutes} min</strong>`;
}


function printTicket() {
    window.print();
}


function initQRScanner(videoElementId, callback) {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        alert('Camera access is not supported in this browser. Use the manual code field instead.');
        return;
    }

    const video = document.getElementById(videoElementId);
    let stopped = false;
    let currentStream = null;

    const stopStream = (s) => {
        if (!s) return;
        try { s.getTracks().forEach(t => t.stop()); } catch (e) { }
    };

    const startScanLoop = () => {
        const canvas = document.createElement('canvas');
        const ctx = canvas.getContext('2d');

        const scan = () => {
            if (stopped) return;
            if (video.readyState === video.HAVE_ENOUGH_DATA) {
                canvas.width = video.videoWidth;
                canvas.height = video.videoHeight;
                ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
                const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height);
                if (typeof jsQR !== 'undefined') {
                    const code = jsQR(imageData.data, imageData.width, imageData.height);
                    if (code && code.data) {
                        stopped = true;
                        stopStream(currentStream);
                        callback(code.data);
                        return;
                    }
                }
            }
            requestAnimationFrame(scan);
        };
        requestAnimationFrame(scan);
    };

    const tryGetUserMedia = (constraints) => navigator.mediaDevices.getUserMedia(constraints);

    
    tryGetUserMedia({ video: { facingMode: 'environment' } })
        .then(stream => {
            currentStream = stream;
            window.__qrStream = stream;
            video.srcObject = stream;
            video.play();
            startScanLoop();
        })
        .catch(() => {
            
            return tryGetUserMedia({ video: { facingMode: 'user' } })
                .then(stream => {
                    currentStream = stream;
                    window.__qrStream = stream;
                    video.srcObject = stream;
                    video.play();
                    startScanLoop();
                })
                .catch(async (err) => {
                    
                    try {
                        const devices = await navigator.mediaDevices.enumerateDevices();
                        const videoDevices = devices.filter(d => d.kind === 'videoinput');
                        if (videoDevices.length === 0) {
                            alert('Camera error: No camera devices were found. Use the manual code field instead.');
                            return;
                        }

                        
                        let chosenId = videoDevices[0].deviceId;
                        if (videoDevices.length > 1) {
                            const labels = videoDevices.map((d, i) => `${i+1}: ${d.label || 'Camera ' + (i+1)}`);
                            const choice = prompt('Multiple cameras found:\n' + labels.join('\n') + '\nEnter the number of the camera to use (or leave blank for first):');
                            const idx = parseInt(choice, 10);
                            if (!Number.isNaN(idx) && idx >= 1 && idx <= videoDevices.length) {
                                chosenId = videoDevices[idx-1].deviceId;
                            }
                        }

                        const stream = await tryGetUserMedia({ video: { deviceId: { exact: chosenId } } });
                        currentStream = stream;
                        window.__qrStream = stream;
                        video.srcObject = stream;
                        video.play();
                        startScanLoop();
                    } catch (e2) {
                        console.error('Camera initialization failed', e2);
                        const msg = e2 && e2.message ? e2.message : 'Requested device not found or access denied.';
                        alert('Camera error: ' + msg + '\nTry granting camera permission or use the manual code input.');
                    }
                });
        });
}

function stopQRScanner() {
    if (window.__qrStream) {
        window.__qrStream.getTracks().forEach(t => t.stop());
        window.__qrStream = null;
    }
}


function ajaxPost(url, data, callback) {
    fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(data)
    })
    .then(r => r.json())
    .then(callback)
    .catch(err => console.error('AJAX error:', err));
}
