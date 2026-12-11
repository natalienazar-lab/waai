/* Festive season switch for the whole site (garland + Santa hat, styles in /assets/css/festive.css).
   MODE: "auto" = on from 1 December to 14 January every year, "on" = always, "off" = never.
   Preview any time with ?festive=1 (or ?festive=0 to hide). */
(function () {
  var MODE = "auto";
  var d = new Date(), m = d.getMonth(), day = d.getDate();
  var on = MODE === "on" || (MODE === "auto" && (m === 11 || (m === 0 && day <= 14)));
  var q = /[?&]festive=([01])/.exec(location.search);
  if (q) on = q[1] === "1";
  if (!on) return;
  document.documentElement.classList.add("festive");
  var l = document.createElement("link");
  l.rel = "stylesheet";
  l.href = "/assets/css/festive.css?v=20261211b";
  document.head.appendChild(l);
})();
