
(() => {
  let lastRef = null;
  let lastStatus = null;

  function send(payload) {
    try {
      chrome.runtime.sendMessage(payload);
    } catch (e) {
    }
  }

  function setStatus(status) {
    if (status === lastStatus) return;
    lastStatus = status;
    send({ type: "status", status });
  }

  function tick() {
    if (document.querySelector("#pane-side, [data-testid='chat-list']")) {
      lastRef = null;
      setStatus("logged_in");
      return;
    }

    const reloadBtn = document.querySelector(
      "div[data-ref] button, span[data-icon='refresh-large'], span[data-icon='refresh-l-light']"
    );
    if (reloadBtn) {
      (reloadBtn.closest("button") || reloadBtn).click();
      setStatus("qr_reloading");
      return;
    }

    const holder = document.querySelector("div[data-ref]");
    const ref = holder && holder.getAttribute("data-ref");
    if (ref && ref !== lastRef) {
      lastRef = ref;
      lastStatus = "qr";
      send({ type: "qr", ref });
    } else if (!ref) {
      setStatus("waiting");
    }
  }

  setInterval(tick, 1000);
  tick();
})();
