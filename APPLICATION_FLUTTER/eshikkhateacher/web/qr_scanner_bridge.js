(function () {
  const instances = {};

  function getOrCreateContainer(viewId) {
    if (instances[viewId] && instances[viewId].container) {
      return instances[viewId].container;
    }

    const container = document.createElement('div');
    container.style.width = '100%';
    container.style.height = '100%';
    container.style.position = 'relative';
    container.style.background = '#0f172a';
    container.style.overflow = 'hidden';
    container.style.borderRadius = '16px';

    const video = document.createElement('video');
    video.setAttribute('autoplay', '');
    video.setAttribute('playsinline', '');
    video.setAttribute('muted', '');
    video.muted = true;
    video.style.width = '100%';
    video.style.height = '100%';
    video.style.objectFit = 'cover';
    container.appendChild(video);

    const frame = document.createElement('div');
    frame.style.position = 'absolute';
    frame.style.top = '50%';
    frame.style.left = '50%';
    frame.style.transform = 'translate(-50%, -50%)';
    frame.style.width = '210px';
    frame.style.height = '210px';
    frame.style.border = '3px solid #10b981';
    frame.style.borderRadius = '18px';
    frame.style.boxShadow = '0 0 0 9999px rgba(15, 23, 42, 0.42)';
    frame.style.pointerEvents = 'none';
    container.appendChild(frame);

    instances[viewId] = {
      container,
      video,
      stream: null,
      timer: null,
      canvas: document.createElement('canvas'),
      lastCode: null,
      lastTime: 0,
    };

    return container;
  }

  async function start(viewId, onCode, onError) {
    const inst = instances[viewId];
    if (!inst) {
      if (onError) onError('ক্যামেরা ভিউ প্রস্তুত নয়।');
      return;
    }

    stop(viewId);

    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      if (onError) onError('এই ব্রাউজারে ক্যামেরা অ্যাক্সেস সমর্থিত নয়। নিচের ম্যানুয়াল/স্ক্যানার বক্স ব্যবহার করুন।');
      return;
    }

    try {
      let stream;
      try {
        stream = await navigator.mediaDevices.getUserMedia({
          video: { facingMode: { ideal: 'environment' } },
          audio: false,
        });
      } catch (_) {
        stream = await navigator.mediaDevices.getUserMedia({ video: true, audio: false });
      }

      inst.stream = stream;
      inst.video.srcObject = stream;
      await inst.video.play();

      let detector = null;
      if ('BarcodeDetector' in window) {
        try {
          detector = new window.BarcodeDetector({ formats: ['qr_code'] });
        } catch (_) {
          detector = null;
        }
      }

      if (!detector && typeof window.jsQR !== 'function') {
        stop(viewId);
        if (onError) {
          onError('QR ডিকোডার লাইব্রেরি লোড হয়নি। ইন্টারনেট সংযোগ যাচাই করে পেজ রিফ্রেশ করুন অথবা নিচের ইনপুট ব্যবহার করুন।');
        }
        return;
      }

      const scanFrame = async () => {
        if (!inst.stream || inst.video.readyState < 2) return;
        let code = null;

        if (detector) {
          try {
            const barcodes = await detector.detect(inst.video);
            if (barcodes && barcodes.length > 0 && barcodes[0].rawValue) {
              code = String(barcodes[0].rawValue).trim();
            }
          } catch (_) {}
        }

        if (!code && typeof window.jsQR === 'function' && inst.video.videoWidth > 0) {
          try {
            const canvas = inst.canvas;
            canvas.width = inst.video.videoWidth;
            canvas.height = inst.video.videoHeight;
            const ctx = canvas.getContext('2d', { willReadFrequently: true });
            ctx.drawImage(inst.video, 0, 0, canvas.width, canvas.height);
            const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height);
            const decoded = window.jsQR(imageData.data, imageData.width, imageData.height, {
              inversionAttempts: 'attemptBoth',
            });
            if (decoded && decoded.data) {
              code = String(decoded.data).trim();
            }
          } catch (_) {}
        }

        if (code) {
          const now = Date.now();
          if (inst.lastCode !== code || now - inst.lastTime > 3000) {
            inst.lastCode = code;
            inst.lastTime = now;
            if (onCode) onCode(code);
          }
        }
      };

      inst.timer = window.setInterval(scanFrame, 280);
    } catch (err) {
      if (onError) {
        onError('ক্যামেরা চালু করা যায়নি। অনুগ্রহ করে ব্রাউজারের ক্যামেরা পারমিশন দিন অথবা নিচের ম্যানুয়াল ইনপুট ব্যবহার করুন।');
      }
    }
  }

  function stop(viewId) {
    const inst = instances[viewId];
    if (!inst) return;

    if (inst.timer) {
      window.clearInterval(inst.timer);
      inst.timer = null;
    }
    if (inst.stream) {
      try {
        inst.stream.getTracks().forEach((t) => t.stop());
      } catch (_) {}
      inst.stream = null;
    }
    if (inst.video) {
      inst.video.srcObject = null;
    }
  }

  window.eShikkhaQrScanner = {
    getOrCreateContainer,
    start,
    stop,
  };
})();
