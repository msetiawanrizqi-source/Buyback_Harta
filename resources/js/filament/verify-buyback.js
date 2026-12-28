import { Html5Qrcode, Html5QrcodeSupportedFormats } from 'html5-qrcode';

document.addEventListener('alpine:init', () => {
    Alpine.data('buybackBarcodeScanner', (options = {}) => ({
        scanMode: options.hardwareMode ? 'hardware' : 'camera',
        cameraActive: false,
        cameraStarting: false,
        cameraMessage: '',
        cameraError: false,
        hardwareCode: '',
        hardwareScanTimer: null,
        scanner: null,
        lastCode: null,
        lastCodeAt: 0,
        lastDecodeMessageAt: 0,
        scanInProgress: false,
        requestSequence: 0,

        init() {
            if (this.scanMode === 'hardware') {
                this.$nextTick(() => this.$refs.hardwareInput?.focus());
            }
        },

        async selectMode(mode) {
            if (mode === this.scanMode) {
                return;
            }

            await this.stopCamera();
            this.scanMode = mode;
            this.cameraMessage = mode === 'hardware'
                ? 'Mode alat scanner aktif. Klik kolom lalu scan QR dengan scanner USB/Bluetooth.'
                : '';
            this.cameraError = false;

            if (mode === 'hardware') {
                await this.$nextTick();
                this.$refs.hardwareInput?.focus();
            }
        },

        queueHardwareScan() {
            window.clearTimeout(this.hardwareScanTimer);
            this.hardwareScanTimer = window.setTimeout(() => this.submitHardwareScan(), 300);
        },

        async submitHardwareScan() {
            window.clearTimeout(this.hardwareScanTimer);
            this.hardwareScanTimer = null;

            const code = this.hardwareCode.trim();

            if (!code || this.scanInProgress) {
                return;
            }

            this.hardwareCode = '';
            await this.handleHardwareScan(code);
        },

        async submitManualLookup(event) {
            const input = event.currentTarget.querySelector('#barcodeInput')?.value ?? '';

            if (this.scanInProgress) {
                return;
            }

            this.scanInProgress = true;
            const requestToken = ++this.requestSequence;
            this.cameraError = false;
            this.cameraMessage = 'Memeriksa kode...';

            try {
                await this.$wire.scanManual(input, requestToken);

                if (requestToken !== this.requestSequence) {
                    return;
                }

                this.cameraMessage = '';
                this.cameraError = !this.$wire.barcodeWasRecognized && !this.$wire.qresWasVerified;
            } catch {
                if (requestToken !== this.requestSequence) {
                    return;
                }

                this.cameraMessage = 'Kode gagal diperiksa. Coba lagi.';
                this.cameraError = true;
            } finally {
                if (requestToken === this.requestSequence) {
                    this.scanInProgress = false;
                }
            }
        },

        async handleHardwareScan(code) {
            if (this.scanInProgress || (code === this.lastCode && Date.now() - this.lastCodeAt < 2000)) {
                return;
            }

            this.scanInProgress = true;
            this.lastCode = code;
            this.lastCodeAt = Date.now();
            this.cameraError = false;
            this.cameraMessage = 'Kode terbaca. Memverifikasi data emas...';
            const requestToken = ++this.requestSequence;

            try {
                await this.$wire.scanBarcode(code, this.scanMode, requestToken);

                if (requestToken !== this.requestSequence) {
                    return;
                }

                this.cameraMessage = '';
                this.cameraError = !this.$wire.barcodeWasRecognized && !this.$wire.qresWasVerified;
            } catch {
                if (requestToken !== this.requestSequence) {
                    return;
                }

                this.cameraMessage = 'Kode terbaca, tetapi gagal dikirim ke aplikasi. Coba scan ulang.';
                this.cameraError = true;
                this.lastCode = null;
            } finally {
                if (requestToken === this.requestSequence) {
                    this.scanInProgress = false;
                }

                if (this.scanMode === 'hardware') {
                    await this.$nextTick();
                    this.$refs.hardwareInput?.focus();
                }
            }
        },

        async startCamera() {
            if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
                this.setCameraError('Kamera memerlukan koneksi aman (HTTPS atau localhost).');
                return;
            }

            if (this.cameraStarting || this.cameraActive) {
                return;
            }

            this.cameraStarting = true;
            this.cameraError = false;
            this.cameraMessage = 'Meminta izin kamera...';

            try {
                await this.$nextTick();
                this.scanner = new Html5Qrcode(this.$refs.reader.id, {
                    formatsToSupport: [
                        Html5QrcodeSupportedFormats.QR_CODE,
                    ],
                    useBarCodeDetectorIfSupported: false,
                    verbose: false,
                });

                const cameras = await Html5Qrcode.getCameras();
                const camera = cameras.find(({ label }) => /back|rear|environment/i.test(label)) || cameras[0];

                if (!camera) {
                    throw new Error('Kamera tidak ditemukan pada perangkat ini.');
                }

                await this.scanner.start(
                    camera.id,
                    {
                        fps: 10,
                    },
                    (decodedText) => this.handleScan(decodedText),
                    () => {
                        if (Date.now() - this.lastDecodeMessageAt < 3000) {
                            return;
                        }

                        this.lastDecodeMessageAt = Date.now();
                        this.cameraMessage = 'QR belum terbaca. Pastikan satu QR terlihat utuh, lalu sesuaikan jarak dan fokus kamera.';
                    },
                );

                this.cameraActive = true;
                this.lastDecodeMessageAt = Date.now();
                this.cameraMessage = 'Scanner aktif. Arahkan QR code ke dalam bingkai.';
            } catch (error) {
                await this.stopCamera();
                const messages = {
                    NotAllowedError: 'Izin kamera ditolak. Izinkan akses kamera pada browser lalu coba lagi.',
                    NotFoundError: 'Kamera tidak ditemukan pada perangkat ini.',
                    NotReadableError: 'Kamera sedang dipakai aplikasi lain. Tutup aplikasi tersebut lalu coba lagi.',
                    OverconstrainedError: 'Kamera tidak mendukung pengaturan video yang diminta.',
                };
                const details = String(error?.message || error || '').slice(0, 180);
                const message = messages[error?.name] || 'Kamera atau scanner tidak dapat dimulai. Periksa izin kamera lalu coba lagi.';
                this.setCameraError(details ? `${message} (${details})` : message);
            } finally {
                this.cameraStarting = false;
            }
        },

        async handleScan(decodedText) {
            if (this.scanInProgress || (decodedText === this.lastCode && Date.now() - this.lastCodeAt < 2000)) {
                return;
            }

            this.scanInProgress = true;
            this.lastCode = decodedText;
            this.lastCodeAt = Date.now();
            this.cameraMessage = 'QR code terbaca. Memverifikasi data emas...';
            const requestToken = ++this.requestSequence;

            try {
                await this.$wire.verifyQR(decodedText, this.scanMode, requestToken);

                if (requestToken !== this.requestSequence) {
                    return;
                }

                this.cameraMessage = '';
                this.cameraError = !this.$wire.qresWasVerified;
                await this.stopCamera();
            } catch {
                if (requestToken !== this.requestSequence) {
                    return;
                }

                this.cameraMessage = 'Barcode terbaca, tetapi gagal dikirim ke aplikasi. Coba scan ulang.';
                this.lastCode = null;
                await this.stopCamera();
            } finally {
                if (requestToken === this.requestSequence) {
                    this.scanInProgress = false;
                }
            }
        },

        setCameraError(message) {
            this.cameraError = true;
            this.cameraMessage = `${message} Scanner USB atau input manual tetap tersedia.`;
        },

        async stopCamera(showMessage = false) {
            this.cameraActive = false;

            if (this.scanner) {
                const scanner = this.scanner;
                this.scanner = null;

                if (scanner.isScanning) {
                    await scanner.stop();
                }

                scanner.clear();
            }

            if (showMessage) {
                this.cameraMessage = 'Kamera dihentikan.';
                this.cameraError = false;
            }
        },

        destroy() {
            window.clearTimeout(this.hardwareScanTimer);
            this.stopCamera();
        },
    }));
});
