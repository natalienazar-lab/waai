/* Article pages (/blog/<slug>/ in English, /uk/blog/<slug>/ in Ukrainian): menu, copy link, newsletter subscription. */
(function(){
  const uk = document.documentElement.lang === "uk";
  const T = (u, e) => uk ? u : e;
  const burger = document.getElementById("burger"), menu = document.getElementById("menu");
  burger.addEventListener("click", () => { const open = menu.classList.toggle("open"); burger.setAttribute("aria-expanded", String(open)); });

  const copy = document.getElementById("copy-link");
  if (copy) copy.addEventListener("click", async () => {
    const url = document.querySelector('link[rel="canonical"]').href;
    try { await navigator.clipboard.writeText(url); copy.querySelector("span").textContent = T("Посилання скопійовано", "Link copied"); }
    catch (e) { window.prompt(T("Скопіюйте посилання:", "Copy the link:"), url); }
  });

  const f = document.getElementById("sub-form");
  if (!f) return;
  f.addEventListener("submit", async e => {
    e.preventDefault();
    const out = document.getElementById("s-sent"), btn = f.querySelector("button[type=submit]");
    const email = f.email.value.trim();
    out.hidden = false;
    if (!/^\S+@\S+\.\S+$/.test(email)) { out.textContent = T("Вкажіть правильну адресу пошти.", "Add a valid email address."); f.email.focus(); return; }
    if (!f.consent.checked) { out.textContent = T("Позначте згоду на отримання листів.", "Please tick the box to agree to receive emails."); return; }
    btn.disabled = true;
    const data = new FormData(f);
    data.set("lang", uk ? "uk" : "en");
    data.set("page", location.pathname.slice(0, 100));
    try {
      const r = await fetch("/subscribe.php", {method:"POST", body:data, headers:{"Accept":"application/json"}});
      const j = await r.json().catch(() => ({}));
      if (r.status === 429) { out.textContent = T("Забагато спроб. Спробуйте трохи пізніше.", "Too many attempts. Please try again a little later."); return; }
      if (!r.ok || !j.ok) throw new Error();
      f.reset();
      out.textContent = T("Дякуємо! Ви підписані. Ми надіслали вітальний лист на " + email + " (якщо не бачите, перевірте папку «Спам»).", "Thank you, you're subscribed! We've sent a welcome email to " + email + " (check your spam folder if you don't see it).");
    } catch (err) {
      out.textContent = T("Не вдалося підписатися. Спробуйте ще раз або напишіть нам на info@wisely-applied-ai.com.", "We couldn't subscribe you. Please try again or email us at info@wisely-applied-ai.com.");
    } finally { btn.disabled = false; }
  });
})();
