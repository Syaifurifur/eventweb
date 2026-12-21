(function () {
  const EXT_VERSION = '1.0.0';
  document.documentElement.dataset.eventhubWaExt = EXT_VERSION;

  function announceReady() {
    window.postMessage(
      { type: 'EVENTHUB_WA_EXT_READY', version: EXT_VERSION },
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
      try {
        chrome.runtime.sendMessage(
          {
            type: 'OPEN_WA_CHAT',
            phone: String(data.phone || ''),
            text: String(data.text || ''),
          },
          (resp) => {
            const lastErr = chrome.runtime.lastError;
            if (lastErr) {
              window.postMessage(
                {
                  type: 'EVENTHUB_WA_OPEN_CHAT_RESULT',
                  requestId,
                  ok: false,
                  error: lastErr.message || 'Ekstensi gagal merespons.',
                },
                window.location.origin
              );
              return;
            }
            window.postMessage(
              {
                type: 'EVENTHUB_WA_OPEN_CHAT_RESULT',
                requestId,
                ok: Boolean(resp && resp.ok),
                reused: Boolean(resp && resp.reused),
                instant: Boolean(resp && resp.instant),
                error: (resp && resp.error) || '',
              },
              window.location.origin
            );
          }
        );
      } catch (err) {
        window.postMessage(
          {
            type: 'EVENTHUB_WA_OPEN_CHAT_RESULT',
            requestId,
            ok: false,
            error: (err && err.message) || 'Tidak dapat terhubung ke ekstensi.',
          },
          window.location.origin
        );
      }
    }
  });

  announceReady();
})();
