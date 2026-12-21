const extApi = (typeof browser !== 'undefined' && browser.runtime) ? browser : chrome;

extApi.runtime.onMessage.addListener((msg, sender, sendResponse) => {
  if (!msg || msg.type !== 'WA_SWITCH_CHAT') {
    return false;
  }

  const phone = String(msg.phone || '').replace(/\D+/g, '');
  const text = String(msg.text || '').trim();
  if (!phone) {
    sendResponse({ ok: false, switched: false });
    return false;
  }

  const isAppReady = Boolean(
    document.querySelector('#pane-side, [data-testid="chat-list"], #side')
  );
  if (!isAppReady) {
    sendResponse({ ok: true, switched: false });
    return false;
  }

  try {
    const link = document.createElement('a');
    link.href =
      'https://api.whatsapp.com/send?phone=' +
      encodeURIComponent(phone) +
      (text ? '&text=' + encodeURIComponent(text) : '');
    link.style.display = 'none';
    document.body.appendChild(link);
    link.click();
    link.remove();
    sendResponse({ ok: true, switched: true });
  } catch (e) {
    sendResponse({ ok: true, switched: false });
  }

  return false;
});
