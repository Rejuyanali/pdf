/*
 * patch.js — ClassX PDF viewer (saveweb2zip backup) ke liye local fix
 *
 * Ye script viewer.mjs se PEHLE load hoti hai aur 3 kaam karti hai:
 *
 * 1. ?url=<signed-pdf-url> dene par automatically ?file=... bana deti hai
 *    (aapki tooti hui "pdfrefix%3D..." wali URL ko bhi repair karti hai),
 *    taaki Apache 403 na de aur viewer proper encoded URL khole.
 *
 * 2. Signed CDN URL ko /proxy.php?target=... se fetch karwati hai
 *    (server-side cURL → CORS + 403 bypass).
 *
 * 3. save_flag=1 hone par Download button visible rehta hai
 *    (ClassX default me save_flag!=1 par download chhup jata hai).
 */
(function () {
  var qs = new URLSearchParams(location.search);

  function b64decode(s) {
    s = s.replace(/\s+/g, "").replace(/-/g, "+").replace(/_/g, "/");
    while (s.length % 4) s += "=";
    return decodeURIComponent(escape(atob(s)));
  }

  // pdfrefix base64 me asli signed URL rakhta hai — usse rebuild karo
  function reconstruct(u) {
    try {
      var outer = new URL(u);
      var pf = outer.searchParams.get("pdfrefix");
      if (!pf) return null;
      var inner = b64decode(pf);          // https://static-db-v2.appx.co.in/notes2/x.pdf
      var real = new URL(inner);
      // baaki params (Expires, KeyName, Signature ...) original query se lo
      outer.searchParams.forEach(function (v, k) {
        if (k !== "pdfrefix") real.searchParams.set(k, v);
      });
      return real.href;
    } catch (e) { return null; }
  }

  var raw = qs.get("url") || qs.get("file");

  if (raw && !qs.get("file")) {
    // ?file missing → ?url ko ?file banaakar reload
    var fixed = reconstruct(raw) || raw;
    location.replace(
      location.pathname + "?file=" + encodeURIComponent(fixed) +
      "&save_flag=" + (qs.get("save_flag") || "1") +
      "&is_encrypted=" + (qs.get("is_encrypted") || "0") +
      "&encryption_version=" + (qs.get("encryption_version") || "1") +
      "&title=" + encodeURIComponent(qs.get("title") || "notes") +
      "&phone=" + encodeURIComponent(qs.get("phone") || "") +
      "&client_url=" + encodeURIComponent(qs.get("client_url") || "")
    );
    return;
  }

  if (raw && /\?pdfrefix=/i.test(raw)) {
    // file khud tooti hui URL hai → repair karke reload
    var fixed2 = reconstruct(raw);
    if (fixed2) {
      qs.set("file", fixed2);
      location.replace(location.pathname + "?" + qs.toString());
      return;
    }
  }

  // ---- signed CDN URLs ko local proxy se guzaro ----
  var patched = false;
  function viaProxy(u) {
    return /^https?:\/\/(static-db[^/]*\.appx\.(co\.in|io)|pdfweb\.classx\.co\.in)/i.test(u) &&
           /[?&](Signature|Expires|KeyName)=/i.test(u);
  }
  function rewrite(o) {
    if (o && typeof o === "object" && typeof o.url === "string" && viaProxy(o.url)) {
      o.url = "proxy.php?target=" + encodeURIComponent(o.url);
      patched = true;
    }
}
  try {
    var pd = Object.getOwnPropertyDescriptor(Window.prototype, "PDFViewerApplication");
    if (pd && pd.configurable && pd.get) {
      Object.defineProperty(window, "PDFViewerApplication", {
        configurable: true,
        get: function () {
          var app = pd.get.call(this);
          if (app && typeof app.open === "function" && !app.__proxied) {
            var orig = app.open.bind(app);
            app.open = function (args) { rewrite(args); return orig(args); };
            app.__proxied = true;
          }
          return app;
        },
        set: pd.set
      });
    }
  } catch (e) { console.warn("patch:", e); }

  // fallback: agar koi direct fetch viewer ki url kare
  var _fetch = window.fetch;
  window.fetch = function (input, init) {
    if (typeof input === "string" && viaProxy(input) && !patched) {
      input = "proxy.php?target=" + encodeURIComponent(input);
    }
    return _fetch.call(this, input, init);
  };

  // ---- save_flag=1 → download button rakho ----
  if (qs.get("save_flag") === "1") {
    document.addEventListener("DOMContentLoaded", function () {
      ["downloadButton", "secondaryDownload"].forEach(function (id) {
        var el = document.getElementById(id);
        if (el) { el.removeAttribute("hidden"); el.style.display = ""; }
      });
    });
  }
})();
