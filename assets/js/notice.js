/* Cookie and privacy notice (GDPR transparency).
   The site sets no cookies and loads no trackers or analytics, so there is nothing to consent to:
   this is a one-time notice. Dismissal is remembered in localStorage ("waai-notice"). */
(function () {
  var KEY = "waai-notice";
  try { if (localStorage.getItem(KEY)) return; } catch (e) {}
  var T = {
    en: { txt: "We don't use advertising or tracking cookies. The site only remembers your language choice in your browser.", link: "Privacy policy", ok: "OK", url: "/privacy/#cookies", label: "About cookies" },
    uk: { txt: "Ми не використовуємо рекламних чи відстежувальних кукі. Сайт лише запам'ятовує вибрану мову у вашому браузері.", link: "Політика конфіденційності", ok: "Зрозуміло", url: "/uk/privacy/#cookies", label: "Про кукі" }
  };
  var CSS = ".cnotice{position:fixed;z-index:50;left:16px;bottom:16px;max-width:440px;display:flex;align-items:center;gap:16px;padding:16px 18px;border-radius:16px;background:#FFFFFF;color:#0F1B2B;border:1px solid rgba(15,27,43,.12);box-shadow:0 18px 50px rgba(15,27,43,.35);font-family:\"Commissioner\",\"Segoe UI\",system-ui,sans-serif;font-size:.9rem;line-height:1.5}"
    + ".cnotice p{margin:0}.cnotice a{color:#3C69CF}"
    + ".cnotice button{flex:none;border:0;border-radius:999px;padding:9px 18px;background:#F4C25B;color:#0F1B2B;font:inherit;font-weight:500;cursor:pointer}"
    + ".cnotice button:hover{background:#F8D07A}"
    + "@media (max-width:560px){.cnotice{left:10px;right:10px;bottom:10px;max-width:none;padding:14px 14px 14px 16px;font-size:.86rem}}";
  function show() {
    var st = document.createElement("style"); st.textContent = CSS; document.head.appendChild(st);
    var t = T[(document.documentElement.lang || "en").slice(0, 2) === "uk" ? "uk" : "en"];
    var box = document.createElement("div");
    box.className = "cnotice";
    box.setAttribute("role", "region");
    box.setAttribute("aria-label", t.label);
    var p = document.createElement("p");
    p.textContent = t.txt + " ";
    var a = document.createElement("a");
    a.href = t.url; a.textContent = t.link;
    p.appendChild(a);
    var b = document.createElement("button");
    b.type = "button"; b.textContent = t.ok;
    b.addEventListener("click", function () {
      try { localStorage.setItem(KEY, "1"); } catch (e) {}
      box.remove();
    });
    box.appendChild(p); box.appendChild(b);
    document.body.appendChild(box);
  }
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", show); else show();
})();
