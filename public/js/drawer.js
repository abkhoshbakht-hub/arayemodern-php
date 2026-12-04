(function () {
  "use strict";

  var burger = document.querySelector(".burger");
  var nav = document.querySelector(".nav");
  var header = document.querySelector(".hdr");
  if (!burger || !nav || !header) return;

  /* ---------- desktop dropdowns ---------- */
  var drops = nav.querySelectorAll("[data-nav-drop]");

  function setDrop(drop, open) {
    var btn = drop.querySelector(".nav-drop-b");
    drop.classList.toggle("is-open", open);
    if (btn) btn.setAttribute("aria-expanded", open ? "true" : "false");
  }

  function closeDrops(except) {
    for (var i = 0; i < drops.length; i++) {
      if (drops[i] !== except) setDrop(drops[i], false);
    }
  }

  for (var d = 0; d < drops.length; d++) {
    (function (drop) {
      var btn = drop.querySelector(".nav-drop-b");
      if (!btn) return;

      btn.addEventListener("click", function (e) {
        e.preventDefault();
        var next = !drop.classList.contains("is-open");
        closeDrops(drop);
        setDrop(drop, next);
      });

      drop.addEventListener("mouseenter", function () {
        if (window.matchMedia("(min-width: 1025px)").matches) {
          closeDrops(drop);
          btn.setAttribute("aria-expanded", "true");
        }
      });

      drop.addEventListener("mouseleave", function () {
        if (!drop.classList.contains("is-open")) {
          btn.setAttribute("aria-expanded", "false");
        }
      });

      drop.addEventListener("focusout", function (e) {
        if (!drop.contains(e.relatedTarget) && !drop.classList.contains("is-open")) {
          btn.setAttribute("aria-expanded", "false");
        }
      });
    })(drops[d]);
  }

  document.addEventListener("click", function (e) {
    if (!e.target.closest("[data-nav-drop]")) closeDrops(null);
  });

  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape") {
      var open = nav.querySelector("[data-nav-drop].is-open");
      if (open) {
        setDrop(open, false);
        var btn = open.querySelector(".nav-drop-b");
        if (btn) btn.focus();
      }
    }
  });

  /* ---------- mobile drawer ---------- */
  var drawer = document.createElement("div");
  drawer.className = "drawer";
  drawer.setAttribute("data-drawer", "");
  drawer.setAttribute("aria-hidden", "true");

  var navWrap = document.createElement("nav");
  navWrap.className = "drawer-nav";
  navWrap.setAttribute("aria-label", nav.getAttribute("aria-label") || "Menu");

  function labelOf(link) {
    var strong = link.querySelector("b");
    if (strong) return strong.textContent.trim();
    return link.textContent.trim();
  }

  for (var c = 0; c < nav.children.length; c++) {
    var child = nav.children[c];

    if (child.matches("a.nav-l")) {
      var link = child.cloneNode(true);
      link.className = "drawer-nav-a";
      navWrap.appendChild(link);
      continue;
    }

    if (!child.matches("[data-nav-drop]")) continue;

    var group = document.createElement("div");
    group.className = "drawer-g";

    var title = document.createElement("span");
    title.className = "drawer-g-t";
    var topBtn = child.querySelector(".nav-drop-b");
    title.textContent = topBtn ? topBtn.textContent.trim() : "";
    group.appendChild(title);

    var panel = child.querySelector(".nav-drop-m");
    if (panel) {
      var seen = {};
      var panelLinks = panel.querySelectorAll("a");
      for (var p = 0; p < panelLinks.length; p++) {
        var href = panelLinks[p].getAttribute("href");
        if (seen[href]) continue;
        seen[href] = true;
        var sub = document.createElement("a");
        sub.className = "drawer-sub-a";
        sub.href = href;
        sub.textContent = labelOf(panelLinks[p]);
        if (panelLinks[p].getAttribute("aria-current")) {
          sub.setAttribute("aria-current", panelLinks[p].getAttribute("aria-current"));
        }
        group.appendChild(sub);
      }
    }

    navWrap.appendChild(group);
  }

  drawer.appendChild(navWrap);

  /* copy the header call-to-action */
  var cta = header.querySelector(".hdr-cta");
  if (cta) {
    var ctaWrap = document.createElement("div");
    ctaWrap.className = "drawer-cta";
    ctaWrap.appendChild(cta.cloneNode(true));
    drawer.appendChild(ctaWrap);
  }

  /* copy the language switcher */
  var lang = header.querySelector(".lang-switcher");
  if (lang) {
    var langWrap = document.createElement("div");
    langWrap.className = "drawer-lang";
    var langLinks = lang.querySelectorAll("a");
    for (var j = 0; j < langLinks.length; j++) {
      var lc = langLinks[j].cloneNode(true);
      if (langLinks[j].getAttribute("aria-current") === "true" || langLinks[j].classList.contains("active")) {
        lc.setAttribute("aria-current", "true");
      } else {
        lc.removeAttribute("aria-current");
      }
      langWrap.appendChild(lc);
    }
    drawer.appendChild(langWrap);
  }

  header.appendChild(drawer);

  var open = false;
  function setOpen(next) {
    open = next;
    drawer.setAttribute("aria-hidden", open ? "false" : "true");
    burger.setAttribute("aria-expanded", open ? "true" : "false");
    document.documentElement.style.overflow = open ? "hidden" : "";
  }

  burger.addEventListener("click", function () { setOpen(!open); });

  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape" && open) { setOpen(false); burger.focus(); }
  });

  /* tapping a link should close it */
  drawer.addEventListener("click", function (e) {
    if (e.target.closest("a")) setOpen(false);
  });

  /* leaving mobile hides the drawer state */
  window.addEventListener("resize", function () {
    if (window.innerWidth > 1024 && open) setOpen(false);
  });
})();
