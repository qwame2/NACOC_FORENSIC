/**
 * Global Smart Pre-Upload Compressor
 * Automatically compresses large images and bloated/scanned PDFs in the browser
 * before form submission or chunked upload, preserving forensic readability.
 */

const IMAGE_MIME_RE = /^image\/(jpeg|jpg|png|webp|bmp)$/i;
const PDF_MIME_RE = /^application\/pdf$/i;

const IMAGE_THRESHOLD_BYTES = 350 * 1024; // 350 KB
const PDF_THRESHOLD_BYTES = 1024 * 1024; // 1 MB
const TARGET_IMAGE_MAX_BYTES = 1.8 * 1024 * 1024; // 1.8 MB (comfortably under 5MB/10MB server rules)
const MAX_RASTER_PDF_PAGES = 40;

const pendingInputTasks = new WeakMap();
const pendingFormTasks = new WeakMap();

let pdfLibsPromise = null;

function formatBytes(bytes) {
    if (!Number.isFinite(bytes) || bytes <= 0) return '0 B';
    const units = ['B', 'KB', 'MB', 'GB'];
    const i = Math.min(units.length - 1, Math.floor(Math.log(bytes) / Math.log(1024)));
    const val = bytes / Math.pow(1024, i);
    return `${val >= 10 || i === 0 ? val.toFixed(0) : val.toFixed(1)} ${units[i]}`;
}

function isCompressibleImage(file) {
    if (!file) return false;
    return IMAGE_MIME_RE.test(file.type || '') || /\.(jpe?g|png|webp|bmp)$/i.test(file.name || '');
}

function isPdfFile(file) {
    if (!file) return false;
    return PDF_MIME_RE.test(file.type || '') || /\.pdf$/i.test(file.name || '');
}

function replaceExtension(filename, newExt) {
    const clean = (filename || 'file').replace(/\.[^.]+$/, '');
    return `${clean}.${newExt}`;
}

async function decodeImageSource(file) {
    if (typeof createImageBitmap === 'function') {
        try {
            const bitmap = await createImageBitmap(file);
            return {
                source: bitmap,
                width: bitmap.width,
                height: bitmap.height,
                cleanup: () => {
                    if (typeof bitmap.close === 'function') bitmap.close();
                },
            };
        } catch {
            // Fall through to HTMLImageElement
        }
    }

    return new Promise((resolve, reject) => {
        const img = new Image();
        const url = URL.createObjectURL(file);
        img.onload = () => {
            resolve({
                source: img,
                width: img.naturalWidth || img.width,
                height: img.naturalHeight || img.height,
                cleanup: () => URL.revokeObjectURL(url),
            });
        };
        img.onerror = () => {
            URL.revokeObjectURL(url);
            reject(new Error('Image decode failed'));
        };
        img.src = url;
    });
}

function canvasToBlob(canvas, mime, quality) {
    return new Promise((resolve) => {
        canvas.toBlob((blob) => resolve(blob), mime, quality);
    });
}

async function compressImage(file) {
    if (!isCompressibleImage(file) || file.size <= IMAGE_THRESHOLD_BYTES) {
        return file;
    }

    let decoded;
    try {
        decoded = await decodeImageSource(file);
    } catch {
        return file;
    }

    try {
        const outputMime = /^image\/webp$/i.test(file.type || '') ? 'image/webp' : 'image/jpeg';
        const outputExt = outputMime === 'image/webp' ? 'webp' : 'jpg';

        const initialMaxDim = file.size > 15 * 1024 * 1024 ? 1600 : 1920;
        const attempts = [
            { maxDim: initialMaxDim, quality: 0.84 },
            { maxDim: initialMaxDim, quality: 0.74 },
            { maxDim: 1400, quality: 0.66 },
        ];

        let bestBlob = null;

        for (const { maxDim, quality } of attempts) {
            let w = decoded.width;
            let h = decoded.height;
            if (w > maxDim || h > maxDim) {
                const ratio = Math.min(maxDim / w, maxDim / h);
                w = Math.max(1, Math.round(w * ratio));
                h = Math.max(1, Math.round(h * ratio));
            }

            const canvas = document.createElement('canvas');
            canvas.width = w;
            canvas.height = h;
            const ctx = canvas.getContext('2d');
            if (!ctx) break;

            if (outputMime === 'image/jpeg') {
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, w, h);
            }
            ctx.imageSmoothingEnabled = true;
            ctx.imageSmoothingQuality = 'high';
            ctx.drawImage(decoded.source, 0, 0, w, h);

            const blob = await canvasToBlob(canvas, outputMime, quality);
            // Release canvas backing memory promptly on huge images
            canvas.width = 0;
            canvas.height = 0;

            if (!blob) continue;
            if (!bestBlob || blob.size < bestBlob.size) {
                bestBlob = blob;
            }
            if (blob.size <= TARGET_IMAGE_MAX_BYTES) {
                break;
            }
        }

        if (bestBlob && bestBlob.size < file.size * 0.92) {
            return new File([bestBlob], replaceExtension(file.name, outputExt), {
                type: outputMime,
                lastModified: file.lastModified || Date.now(),
            });
        }

        return file;
    } finally {
        decoded.cleanup();
    }
}

async function loadPdfLibs() {
    if (!pdfLibsPromise) {
        pdfLibsPromise = Promise.all([
            import('pdf-lib'),
            import('pdfjs-dist'),
            import('pdfjs-dist/build/pdf.worker.min.mjs?url'),
        ]).then(([pdfLib, pdfjs, workerMod]) => {
            pdfjs.GlobalWorkerOptions.workerSrc = workerMod.default;
            return { PDFDocument: pdfLib.PDFDocument, pdfjs };
        });
    }
    return pdfLibsPromise;
}

async function compressPdf(file, onProgress) {
    if (!isPdfFile(file) || file.size <= PDF_THRESHOLD_BYTES) {
        return file;
    }

    let PDFDocument;
    let pdfjs;
    try {
        ({ PDFDocument, pdfjs } = await loadPdfLibs());
    } catch {
        return file;
    }

    try {
        const rawBytes = new Uint8Array(await file.arrayBuffer());
        let bestBytes = rawBytes;

        // Pass 1: Lossless structural optimization (object streams & deduplication)
        try {
            const doc = await PDFDocument.load(rawBytes, { ignoreEncryption: true });
            const optimized = await doc.save({ useObjectStreams: true, addDefaultPage: false });
            if (optimized.byteLength < bestBytes.byteLength) {
                bestBytes = optimized;
            }
        } catch {
            // Encrypted or malformed structure; continue to Pass 2 check
        }

        // If lossless pass already brought it under 2 MB with >= 20% savings, keep crisp vectors
        if (bestBytes.byteLength <= 2 * 1024 * 1024 && bestBytes.byteLength < rawBytes.byteLength * 0.8) {
            return new File([bestBytes], file.name, {
                type: 'application/pdf',
                lastModified: file.lastModified || Date.now(),
            });
        }

        // Pass 2: Smart rasterize-and-recompress for bloated scanned PDFs (> 2 MB)
        if (bestBytes.byteLength > 2 * 1024 * 1024) {
            try {
                const loadingTask = pdfjs.getDocument({ data: rawBytes.slice() });
                const pdf = await loadingTask.promise;
                const numPages = pdf.numPages;

                if (numPages > 0 && numPages <= MAX_RASTER_PDF_PAGES) {
                    const outDoc = await PDFDocument.create();
                    const scale = numPages > 15 ? 1.35 : 1.6;
                    const jpegQuality = numPages > 15 ? 0.74 : 0.78;

                    for (let pageNum = 1; pageNum <= numPages; pageNum++) {
                        if (typeof onProgress === 'function') {
                            onProgress(`Compressing PDF page ${pageNum}/${numPages}...`);
                        }

                        const page = await pdf.getPage(pageNum);
                        const viewport = page.getViewport({ scale });
                        const canvas = document.createElement('canvas');
                        canvas.width = Math.max(1, Math.round(viewport.width));
                        canvas.height = Math.max(1, Math.round(viewport.height));
                        const ctx = canvas.getContext('2d');
                        if (!ctx) continue;

                        ctx.fillStyle = '#ffffff';
                        ctx.fillRect(0, 0, canvas.width, canvas.height);

                        await page.render({ canvasContext: ctx, viewport }).promise;
                        const jpgBlob = await canvasToBlob(canvas, 'image/jpeg', jpegQuality);
                        canvas.width = 0;
                        canvas.height = 0;

                        if (!jpgBlob) continue;
                        const jpgBytes = new Uint8Array(await jpgBlob.arrayBuffer());
                        const embedded = await outDoc.embedJpg(jpgBytes);
                        const origViewport = page.getViewport({ scale: 1 });
                        const outPage = outDoc.addPage([origViewport.width, origViewport.height]);
                        outPage.drawImage(embedded, {
                            x: 0,
                            y: 0,
                            width: origViewport.width,
                            height: origViewport.height,
                        });
                    }

                    const rasterBytes = await outDoc.save({ useObjectStreams: true });
                    if (rasterBytes.byteLength < bestBytes.byteLength) {
                        bestBytes = rasterBytes;
                    }
                }
            } catch {
                // Keep Pass 1 or original if PDF.js rendering fails
            }
        }

        if (bestBytes.byteLength < rawBytes.byteLength * 0.85) {
            return new File([bestBytes], file.name, {
                type: 'application/pdf',
                lastModified: file.lastModified || Date.now(),
            });
        }

        return file;
    } catch {
        return file;
    }
}

async function compressFile(file, onProgress) {
    if (!file) return file;
    if (isCompressibleImage(file)) {
        return compressImage(file);
    }
    if (isPdfFile(file)) {
        return compressPdf(file, onProgress);
    }
    return file;
}

async function compressFiles(files, onProgress) {
    const list = Array.from(files || []);
    const results = [];
    for (let i = 0; i < list.length; i++) {
        const f = list[i];
        if (typeof onProgress === 'function' && list.length > 1) {
            onProgress(`Optimizing file ${i + 1}/${list.length}: ${f.name}`);
        }
        results.push(await compressFile(f, onProgress));
    }
    return results;
}

let toastEl = null;
let toastHideTimer = null;

function showCompressorToast(message, tone = 'info', autoHideMs = 0) {
    if (typeof document === 'undefined' || !document.body) return;

    if (!toastEl) {
        toastEl = document.createElement('div');
        toastEl.id = 'smart-compressor-toast';
        toastEl.style.cssText = [
            'position:fixed',
            'right:16px',
            'bottom:16px',
            'z-index:99999',
            'max-width:360px',
            'padding:10px 14px',
            'border-radius:10px',
            'font-family:system-ui,-apple-system,sans-serif',
            'font-size:12px',
            'font-weight:600',
            'line-height:1.4',
            'box-shadow:0 10px 25px rgba(15,23,42,0.18)',
            'transition:opacity 0.2s ease, transform 0.2s ease',
            'pointer-events:none',
        ].join(';');
        document.body.appendChild(toastEl);
    }

    if (toastHideTimer) {
        clearTimeout(toastHideTimer);
        toastHideTimer = null;
    }

    const palette = tone === 'success'
        ? { bg: '#065f46', color: '#ecfdf5', border: '1px solid #10b981' }
        : { bg: '#0f172a', color: '#f8fafc', border: '1px solid #334155' };

    toastEl.style.background = palette.bg;
    toastEl.style.color = palette.color;
    toastEl.style.border = palette.border;
    toastEl.style.opacity = '1';
    toastEl.style.transform = 'translateY(0)';
    toastEl.textContent = message;

    if (autoHideMs > 0) {
        toastHideTimer = setTimeout(() => {
            if (!toastEl) return;
            toastEl.style.opacity = '0';
            toastEl.style.transform = 'translateY(6px)';
        }, autoHideMs);
    }
}

function shouldHandleInput(input) {
    if (!input || input.tagName !== 'INPUT' || input.type !== 'file') return false;
    if (input.hasAttribute('data-no-compress')) return false;
    if (input.dataset.smartCompressorInternal === '1') return false;
    return true;
}

function trackFormTask(form, promise) {
    if (!form) return;
    let set = pendingFormTasks.get(form);
    if (!set) {
        set = new Set();
        pendingFormTasks.set(form, set);
    }
    set.add(promise);
    promise.finally(() => set.delete(promise));
}

async function waitForForm(form) {
    const set = form ? pendingFormTasks.get(form) : null;
    if (!set || set.size === 0) return;
    await Promise.all(Array.from(set));
}

function attachGlobalListeners() {
    if (typeof document === 'undefined' || window.__smartCompressorInitialized) return;
    window.__smartCompressorInitialized = true;

    document.addEventListener('change', (event) => {
        const input = event.target;
        if (!shouldHandleInput(input) || !input.files || input.files.length === 0) return;

        const originalFiles = Array.from(input.files);
        const needsCompression = originalFiles.some((f) =>
            (isCompressibleImage(f) && f.size > IMAGE_THRESHOLD_BYTES) ||
            (isPdfFile(f) && f.size > PDF_THRESHOLD_BYTES)
        );

        if (!needsCompression) return;

        const totalBefore = originalFiles.reduce((acc, f) => acc + f.size, 0);
        showCompressorToast(`Optimizing ${originalFiles.length} file(s) (${formatBytes(totalBefore)})...`, 'info');

        const task = (async () => {
            const compressed = await compressFiles(originalFiles, (msg) => {
                showCompressorToast(msg, 'info');
            });

            const totalAfter = compressed.reduce((acc, f) => acc + f.size, 0);
            const changed = compressed.some((f, idx) => f !== originalFiles[idx]);

            if (changed && typeof DataTransfer !== 'undefined') {
                const dt = new DataTransfer();
                compressed.forEach((f) => dt.items.add(f));
                input.dataset.smartCompressorInternal = '1';
                try {
                    input.files = dt.files;
                } finally {
                    delete input.dataset.smartCompressorInternal;
                }
            }

            if (totalAfter < totalBefore * 0.95) {
                const pct = Math.round(((totalBefore - totalAfter) / totalBefore) * 100);
                showCompressorToast(
                    `Compressed: ${formatBytes(totalBefore)} → ${formatBytes(totalAfter)} (${pct}% smaller)`,
                    'success',
                    4500
                );
            } else {
                showCompressorToast(`Files ready (${formatBytes(totalAfter)})`, 'success', 2500);
            }
        })();

        pendingInputTasks.set(input, task);
        trackFormTask(input.form, task);
    }, true);

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!form || form.tagName !== 'FORM') return;
        const set = pendingFormTasks.get(form);
        if (!set || set.size === 0) return;

        event.preventDefault();
        event.stopImmediatePropagation();
        showCompressorToast('Finishing file compression before upload...', 'info');

        waitForForm(form).then(() => {
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                form.submit();
            }
        });
    }, true);
}

attachGlobalListeners();

export const SmartCompressor = {
    compressFile,
    compressFiles,
    waitForForm,
    formatBytes,
    getInputPromise: (input) => pendingInputTasks.get(input) || Promise.resolve(),
};

if (typeof window !== 'undefined') {
    window.SmartCompressor = SmartCompressor;
}

export default SmartCompressor;

