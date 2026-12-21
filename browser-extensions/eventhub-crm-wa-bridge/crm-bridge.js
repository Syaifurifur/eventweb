(function () {
  const EXT_VERSION = '1.0.0';
  const extApi = (typeof browser !== 'undefined' && browser.runtime) ? browser : chrome;
  document.documentElement.dataset.eventhubWaExt = EXT_VERSION;

  function announceReady() {
    window.postMessage(
      { type: 'EVENTHUB_WA_EXT_READY', version: EXT_VERSION },
      window.location.origin
    );
  }

  function postResult(requestId, resp, fallbackError) {
    window.postMessage(
      {
        type: 'EVENTHUB_WA_OPEN_CHAT_RESULT',
        requestId,
        ok: Boolean(resp && resp.ok),
        reused: Boolean(resp && resp.reused),
        instant: Boolean(resp && resp.instant),
        error: (resp && resp.error) || fallbackError || '',
      },
      window.location.origin
    );
  }

  window.addEventListener('message', (event) => {
    if (event.source !== window || event.origin !== window.location.origin) {
      return;
    }
    const data = event.data;
    if (!data || typeof data !== 'object') {
      return;
    }

    if (data.type === 'EVENTHUB_WA_EXT_PING') {
      announceReady();
      return;
    }

    if (data.type === 'EVENTHUB_WA_OPEN_CHAT') {
      const requestId = data.requestId || '';
      const payload = {
        type: 'OPEN_WA_CHAT',
        phone: String(data.phone || ''),
        text: String(data.text || ''),
      };
      try {
        // Firefox returns a Promise from browser.runtime.sendMessage; Chrome accepts a callback
        if (typeof browser !== 'undefined' && browser.runtime && extApi === browser) {
          extApi.runtime
            .sendMessage(payload)
            .then((resp) => postResult(requestId, resp))
            .catch((err) => postResult(requestId, null, (err && err.message) || 'Ekstensi gagal merespons.'));
          return;
        }

        extApi.runtime.sendMessage(payload, (resp) => {
          const lastErr = extApi.runtime.lastError;
          if (lastErr) {
            postResult(requestId, null, lastErr.message || 'Ekstensi gagal merespons.');
            return;
          }
          postResult(requestId, resp);
        });
      } catch (err) {
        postResult(requestId, null, (err && err.message) || 'Tidak dapat terhubung ke ekstensi.');
      }
    }
  });

  announceReady();
})();
