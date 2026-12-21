const extApi = (typeof browser !== 'undefined' && browser.runtime && browser.tabs) ? browser : chrome;

extApi.runtime.onMessage.addListener((msg, sender, sendResponse) => {
  if (!msg || msg.type !== 'OPEN_WA_CHAT') {
    return false;
  }

  const phone = String(msg.phone || '').replace(/\D+/g, '');
  const text = String(msg.text || '').trim();
  if (!phone) {
    sendResponse({ ok: false, error: 'Nomor WhatsApp tidak valid.' });
    return false;
  }

  const targetUrl =
    'https://web.whatsapp.com/send?phone=' +
    encodeURIComponent(phone) +
    (text ? '&text=' + encodeURIComponent(text) : '');

  (async () => {
    try {
      const tabs = await extApi.tabs.query({ url: 'https://web.whatsapp.com/*' });

      if (Array.isArray(tabs) && tabs.length > 0) {
        // Prefer an active tab, otherwise the most recently accessed / first matching tab
        tabs.sort((a, b) => {
          if (Boolean(a.active) !== Boolean(b.active)) return a.active ? -1 : 1;
          return Number(b.lastAccessed || 0) - Number(a.lastAccessed || 0);
        });
        const existingTab = tabs[0];

        try {
          await extApi.windows.update(existingTab.windowId, { focused: true });
        } catch (e) {}
        await extApi.tabs.update(existingTab.id, { active: true });

        // Attempt instant in-app chat switch without full page reload
        let switchedInstantly = false;
        try {
          const resp = await extApi.tabs.sendMessage(existingTab.id, {
            type: 'WA_SWITCH_CHAT',
            phone,
            text,
          });
          switchedInstantly = Boolean(resp && resp.ok && resp.switched);
        } catch (e) {
          switchedInstantly = false;
        }

        // Fallback: reuse the exact same tab URL (still 0 new tabs)
        if (!switchedInstantly) {
          await extApi.tabs.update(existingTab.id, { url: targetUrl, active: true });
        }

        sendResponse({ ok: true, reused: true, instant: switchedInstantly });
        return;
      }

      // No WhatsApp Web tab is open yet — open exactly 1 tab
      await extApi.tabs.create({ url: targetUrl, active: true });
      sendResponse({ ok: true, reused: false, instant: false });
    } catch (err) {
      sendResponse({ ok: false, error: (err && err.message) || 'Gagal mengarahkan ke tab WhatsApp Web.' });
    }
  })();

  return true;
});
