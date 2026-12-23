// SaaS Admin: alternar pestañas de Estadísticas/Empresas/Suscripciones/Planes/Pagos.
// Se define como global INMEDIATO (no dentro de DOMContentLoaded) para que los
// onclick="switchTab(...)" inline funcionen en cuanto se carga el script,
// tanto en la primera carga como tras navegar vía SPA.
window.switchTab = function (name, btn) {
  document.querySelectorAll('.saas-section').forEach(function (s) { s.classList.remove('active'); s.style.display = 'none'; });
  document.querySelectorAll('.saas-tabs .tab').forEach(function (t) { t.classList.remove('active'); });
  var sec = document.getElementById('sec-' + name);
  if (sec) { sec.classList.add('active'); sec.style.display = 'block'; }
  if (btn) btn.classList.add('active');
};

document.addEventListener("DOMContentLoaded", () => {
  // Initialize Lucide icons if available
  if (window.lucide && typeof window.lucide.createIcons === "function") {
    window.lucide.createIcons();
  }

  const toggleButtons = document.querySelectorAll(".billing-toggle button");
  const priceCards = document.querySelectorAll(".price-card");

  toggleButtons.forEach(button => {
    button.addEventListener("click", () => {
      toggleButtons.forEach(btn => btn.classList.remove("active"));
      button.classList.add("active");

      const period = button.dataset.period;
      const periodLabel = period === "yearly" ? "/año" : "/mes";
      priceCards.forEach(card => {
        const price = card.dataset[period];
        if (!price) return;
        const priceElement = card.querySelector(".price");
        const periodElement = card.querySelector("small");
        priceElement.textContent = `$${price}`;
        periodElement.textContent = periodLabel;
      });
    });
  });

  // Register: select plan card (updates hidden input + highlight)
  const planCards = document.querySelectorAll(".plan-card");
  const planInput = document.getElementById("selectedPlan");
  if (planCards.length && planInput) {
    planCards.forEach(card => {
      card.addEventListener("click", () => {
        planCards.forEach(c => c.style.border = "");
        card.style.border = "2px solid var(--primary)";
        planInput.value = card.dataset.plan;
      });
    });
  }

  function syncPosition(select) {
    const input = document.getElementById('empPositionName');
    if (!input) return;
    input.style.display = select.value === '__new__' ? 'block' : 'none';
  }
  document.addEventListener('change', event => {
    if (event.target.id === 'empPositionSelect') syncPosition(event.target);
  });
  document.addEventListener('modal:filled', event => {
    const select = event.target.querySelector('#empPositionSelect');
    if (select) syncPosition(select);
  });

  // ---- Menú público colapsable (navbar) ----
  // Todo el estado vive en la clase `.open` y en `aria-expanded`; el CSS decide
  // la forma. Así el menú se cierra de verdad en vez de dejar estilos sueltos.
  const menuButton = document.querySelector(".menu-toggle");
  const navMenu = document.querySelector(".nav-menu");

  if (menuButton && navMenu) {
    const setMenu = (open) => {
      navMenu.classList.toggle("open", open);
      menuButton.setAttribute("aria-expanded", open ? "true" : "false");
      menuButton.setAttribute("aria-label", open ? "Cerrar menú" : "Abrir menú");
    };

    menuButton.addEventListener("click", (e) => {
      e.stopPropagation();
      setMenu(!navMenu.classList.contains("open"));
    });

    // Navegar a un ancla dentro de la misma página no recarga: cerramos a mano.
    navMenu.querySelectorAll("a").forEach((link) => {
      link.addEventListener("click", () => setMenu(false));
    });

    document.addEventListener("click", (e) => {
      if (!navMenu.classList.contains("open")) return;
      if (navMenu.contains(e.target) || menuButton.contains(e.target)) return;
      setMenu(false);
    });

    document.addEventListener("keydown", (e) => {
      if (e.key === "Escape" && navMenu.classList.contains("open")) {
        setMenu(false);
        menuButton.focus();
      }
    });

    // Si la ventana crece hasta el diseño de escritorio, el panel flotante
    // debe cerrarse o se queda pegado encima del contenido.
    window.addEventListener("resize", () => {
      if (window.innerWidth > 1200 && navMenu.classList.contains("open")) setMenu(false);
    });
  }

  // Sidebar mobile toggle
  const sidebarToggle = document.getElementById("sidebarToggle");
  const sidebar = document.getElementById("sidebar");
  if (sidebarToggle && sidebar) {
    const setSidebar = (open) => {
      sidebar.classList.toggle("open", open);
      sidebarToggle.setAttribute("aria-expanded", String(open));
      sidebarToggle.setAttribute("aria-label", open ? "Cerrar menú" : "Abrir menú");
    };
    sidebarToggle.setAttribute("aria-controls", sidebar.id);
    setSidebar(false);
    sidebarToggle.addEventListener("click", () => {
      setSidebar(!sidebar.classList.contains("open"));
    });
    document.addEventListener("click", (event) => {
      if (!sidebar.contains(event.target) && !sidebarToggle.contains(event.target)) setSidebar(false);
      if (sidebar.contains(event.target) && event.target.closest("a")) setSidebar(false);
    });
    document.addEventListener("keydown", (event) => {
      if (event.key === "Escape" && sidebar.classList.contains("open")) { setSidebar(false); sidebarToggle.focus(); }
    });
    window.addEventListener("resize", () => { if (window.innerWidth > 900) setSidebar(false); });
  }

  // Restore controls after opening a read-only detail dialog.
  function setModalReadOnly(modal, readOnly) {
    modal.querySelectorAll('input, select, textarea, button[type="submit"]').forEach(field => {
      if (readOnly) {
        field.dataset.viewDisabled = field.disabled ? '1' : '0';
        field.disabled = true;
        if (field.matches('button[type="submit"]')) field.hidden = true;
      } else if (field.dataset.viewDisabled !== undefined) {
        field.disabled = field.dataset.viewDisabled === '1';
        delete field.dataset.viewDisabled;
        if (field.matches('button[type="submit"]')) field.hidden = false;
      }
    });
  }

  // Global modal handlers
  window.openModal = (id) => {
    const modal = document.getElementById(id);
    if (modal) {
      setModalReadOnly(modal, false);
      // Reset de campo "nuevo puesto" de empleados al abrir el modal
      const positionSelect = modal.querySelector("#empPositionSelect");
      const positionName = modal.querySelector("#empPositionName");
      if (positionSelect && positionName) {
        positionSelect.value = "0";
        positionName.style.display = "none";
      }
      modal.classList.add("open");
      const firstInput = modal.querySelector("input, select, textarea");
      if (firstInput) firstInput.focus();
    }
  };
  window.closeModal = (id) => {
    const modal = document.getElementById(id);
    if (modal) modal.classList.remove("open");
  };

  // Close modal on overlay background click or Escape key
  document.querySelectorAll(".modal-overlay").forEach(overlay => {
    overlay.addEventListener("click", (e) => {
      if (e.target === overlay) overlay.classList.remove("open");
    });
  });
  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape") {
      document.querySelectorAll(".modal-overlay.open").forEach(m => m.classList.remove("open"));
    }
  });

  // Tabs (competencies / reports)
  document.querySelectorAll(".tab").forEach(tab => {
    tab.addEventListener("click", () => {
      const group = tab.closest(".competency-tabs");
      if (group) {
        group.querySelectorAll(".tab").forEach(t => t.classList.remove("active"));
        tab.classList.add("active");
        const tabId = tab.dataset.tab;
        document.querySelectorAll(".tab-content").forEach(content => {
          const isMatch = content.id === `tab-${tabId}`;
          content.classList.toggle("active", isMatch);
        });
      }
    });
  });

  // Settings tabs
  document.querySelectorAll(".settings-nav-link").forEach(link => {
    link.addEventListener("click", () => {
      document.querySelectorAll(".settings-nav-link").forEach(l => l.classList.remove("active"));
      link.classList.add("active");
      const target = link.getAttribute("href");
      const section = document.querySelector(target);
      if (section) section.scrollIntoView({ behavior: "smooth" });
    });
  });

  // Auth: toggle password visibility
  const togglePass = document.getElementById("togglePass");
  const passwordInput = document.getElementById("password");
  if (togglePass && passwordInput) {
    togglePass.addEventListener("click", () => {
      const isHidden = passwordInput.type === "password";
      passwordInput.type = isHidden ? "text" : "password";
      const icon = togglePass.querySelector("[data-lucide]");
      if (icon) icon.setAttribute("data-lucide", isHidden ? "eye-off" : "eye");
      if (window.lucide) window.lucide.createIcons();
    });
  }

  // Auth: demo account chips fill the form
  document.querySelectorAll(".demo-chip").forEach(chip => {
    chip.addEventListener("click", () => {
      const email = document.getElementById("email");
      const pass = document.getElementById("password");
      if (email) {
        email.value = chip.dataset.email;
        email.dispatchEvent(new Event("input"));
      }
      if (pass) pass.value = chip.dataset.pass;
      if (email) email.focus();
    });
  });

  // Generic edit-modal helper: populates a modal's fields from data attributes
  window.openEditModal = (modalId, data, readOnly = false) => {
    const modal = document.getElementById(modalId);
    if (!modal) return;
    setModalReadOnly(modal, false);
    const idInput = modal.querySelector('input[name="id"]');
    if (idInput && data.id !== undefined) idInput.value = data.id;
    const actionInput = modal.querySelector('input[name="action"]');
    if (actionInput) actionInput.value = "update";
    // Populate form controls by name
    for (const [key, value] of Object.entries(data)) {
      const field = modal.querySelector(`[name="${key}"]`);
      if (!field) continue;
      if (field.tagName === "SELECT") {
        field.value = String(value === null || value === undefined ? "" : value);
      } else if (field.type === "checkbox") {
        field.checked = value === true || value === 1 || value === "1";
      } else {
        field.value = value === null || value === undefined ? "" : value;
      }
    }
    // Update the modal title to "Editar"
    const title = modal.querySelector(".modal-header h2");
    if (title) {
      if (!title.dataset.createTitle) title.dataset.createTitle = title.textContent;
      const label = title.dataset.createTitle.replace(/^(Nuevo|Nueva)\s+/i, '');
      title.textContent = readOnly ? 'Ver ' + label : (title.dataset.editTitle || 'Editar ' + label);
    }
    // Los campos sensibles (p. ej. contraseñas) se limpian al abrir para no
    // reutilizar un valor escrito en una edición anterior.
    modal.querySelectorAll("[data-edit-clear]").forEach(el => { el.value = ""; });
    setModalReadOnly(modal, readOnly);
    modal.classList.add("open");
    modal.dispatchEvent(new CustomEvent("modal:filled", { bubbles: true }));
  };

  // Generic delete helper: posts {action:delete,id} to the action endpoint
  window.confirmDelete = (message, url, id) => {
    if (!window.confirm(message)) return;
    const form = document.createElement("form");
    form.method = "POST";
    form.action = url;
    form.style.display = "none";
    const data = { action: "delete", id: String(id), csrf_token: window.CSRF_TOKEN || "" };
    for (const [k, v] of Object.entries(data)) {
      const input = document.createElement("input");
      input.type = "hidden";
      input.name = k;
      input.value = v;
      form.appendChild(input);
    }
    document.body.appendChild(form);
    form.submit();
  };

  // Row action buttons via data attributes (delegated so quotes never break the HTML)
  document.body.addEventListener("click", (e) => {
    const createPosition = e.target.closest('[data-position-create]');
    if (createPosition) {
      const modal = document.getElementById('positionModal');
      if (!modal) return;
      modal.querySelector('form').reset();
      modal.querySelector('input[name="action"]').value = 'create';
      modal.querySelector('input[name="id"]').value = '';
      modal.querySelector('.modal-header h2').textContent = 'Nuevo puesto';
      window.openModal('positionModal');
      return;
    }
    const editBtn = e.target.closest("[data-edit]");
    if (editBtn) {
      const data = {};
      for (const [k, v] of Object.entries(editBtn.dataset)) {
        if (k === "edit") continue;
        data[k] = v;
      }
      window.openEditModal(editBtn.dataset.edit, data, editBtn.dataset.view === "true");
      return;
    }
    const delBtn = e.target.closest("[data-delete]");
    if (delBtn) {
      window.confirmDelete(delBtn.dataset.msg, delBtn.dataset.delete, delBtn.dataset.id);
    }
  });

  // Reset a modal to its "create" state when opened fresh
  document.querySelectorAll("[data-reset-on-open]").forEach(btn => {
    btn.addEventListener("click", () => {
      const modalId = btn.getAttribute("data-reset-on-open");
      const modal = document.getElementById(modalId);
      if (!modal) return;
      const actionInput = modal.querySelector('input[name="action"]');
      if (actionInput) actionInput.value = "create";
      const idInput = modal.querySelector('input[name="id"]');
      if (idInput) idInput.value = "";
      const title = modal.querySelector(".modal-header h2");
      if (title && title.dataset.createTitle) title.textContent = title.dataset.createTitle;
      modal.querySelector("form") && modal.querySelector("form").reset();
    });
  });

  // Topbar: user dropdown menu
  const userMenu = document.getElementById("userMenu");
  const userMenuBtn = document.getElementById("userMenuBtn");
  if (userMenu && userMenuBtn) {
    userMenuBtn.addEventListener("click", (e) => {
      e.stopPropagation();
      const isOpen = userMenu.classList.toggle("open");
      userMenuBtn.setAttribute("aria-expanded", isOpen ? "true" : "false");
    });
    // Close when clicking outside
    document.addEventListener("click", (e) => {
      if (!userMenu.contains(e.target) && userMenu.classList.contains("open")) {
        userMenu.classList.remove("open");
        userMenuBtn.setAttribute("aria-expanded", "false");
      }
    });
    // Close on Escape
    document.addEventListener("keydown", (e) => {
      if (e.key === "Escape" && userMenu.classList.contains("open")) {
        userMenu.classList.remove("open");
        userMenuBtn.setAttribute("aria-expanded", "false");
      }
    });
  }

  // ================================================================
  // Navegación SPA: cambiar de sección del panel sin recargar la página.
  // ================================================================
  const SPA = {
    mainSel: "main.app-content",
    exclusions: /(^actions\/|\?)|\b(download|chat-attachment|logout|switch-account|login|register|logout|forgot-password|reset-password|verify|index|pricing|contact|solicitar-informacion|team-member|noticias|noticia|noticias-admin)\.php$/,
    getMain() { return document.querySelector(this.mainSel); },

    syncStyles(version) {
      if (!/^[0-9a-f]{1,12}$/i.test(version || "")) return Promise.resolve();
      const current = document.querySelector('link[rel="stylesheet"][href*="css/style.css"]');
      if (!current) return Promise.resolve();
      const url = new URL(current.href, location.href);
      if (url.searchParams.get("v") === version) return Promise.resolve();
      url.searchParams.set("v", version);
      return new Promise(resolve => {
        const next = current.cloneNode();
        let finished = false;
        const done = loaded => {
          if (finished) return;
          finished = true;
          if (loaded) current.remove(); else next.remove();
          resolve();
        };
        next.onload = () => done(true);
        next.onerror = () => done(false);
        next.href = url.href;
        current.parentNode.insertBefore(next, current.nextSibling);
        setTimeout(() => done(false), 5000);
      });
    },

    // ¿Este href debe navegar por AJAX?
    isSpaHref(href) {
      // Las páginas públicas no tienen el contenedor del panel.
      if (!this.getMain()) return false;
      if (!href) return false;
      if (/^([a-z]+:)?\/\//.test(href)) return false;           // absoluto
      if (/([?&])export=/.test(href)) return false;             // exportaciones/descargas
      const clean = href.split("#")[0].split("?")[0];
      if (!/\.php$/i.test(clean)) return false;                 // no es .php
      if (/^actions\//i.test(clean)) return false;              // endpoints POST
      if (this.exclusions.test(clean)) return false;            // páginas públicas/flujo
      return true;
    },

    // Re-ejecutar los <script> inline que vienen en el HTML inyectado.
    // Nota: NO se usa eval()/new Function() porque el CSP bloquea 'unsafe-eval'
    // (script-src 'self' 'unsafe-inline'). Se inyectan como elementos <script>
    // reales, que el navegador ejecuta de forma síncrona y sin violar el CSP.
    runScripts(html) {
      const regex = /<script\b[^>]*>([\s\S]*?)<\/script\s*>/gi;
      let m;
      const target = document.body || document.head;
      while ((m = regex.exec(html)) !== null) {
        const code = m[1] ?? "";
        if (!code.trim()) continue;
        try {
          const s = document.createElement("script");
          s.text = code;
          target.appendChild(s);
          if (s.parentNode) s.parentNode.removeChild(s);
        } catch (err) {
          console.error("SPA script:", err);
        }
      }
    },

    // Re-enlazar contenido que, en app.js, se enlazaba una sola vez al cargar.
    rebind() {
      const main = this.getMain();
      if (!main) return;
      if (window.lucide && typeof window.lucide.createIcons === "function") {
        try { window.lucide.createIcons(); } catch (e) {}
      }
      // Algunos componentes no usan lucide; recrearlos ya está hecho arriba.
    },

    // Cargar una sección vía AJAX y reemplazar el contenido del <main>.
    loadPage(url, { push = true, preserveScroll = false, filterUpdate = false } = {}) {
      const sep = url.includes("?") ? "&" : "?";
      const full = url + sep + "ajax=1";
      const main = this.getMain();
      if (!main) return Promise.resolve();
      const scrollPosition = { left: window.scrollX, top: window.scrollY };
      const focusedId = document.activeElement && document.activeElement.id;
      const focusedField = document.activeElement;
      const focusedName = focusedField?.closest('form[data-live-filter]') ? focusedField.name : null;
      const selection = focusedName && typeof focusedField.selectionStart === 'number' ? [focusedField.selectionStart, focusedField.selectionEnd] : null;
      if (this.requestController) this.requestController.abort();
      const controller = new AbortController();
      this.requestController = controller;
      main.setAttribute("aria-busy", "true");
      let skeleton = null;
      const skeletonTimer = filterUpdate ? null : setTimeout(() => {
        if (controller.signal.aborted || this.requestController !== controller) return;
        skeleton = document.createElement('div');
        skeleton.className = 'pm-page-skeleton';
        skeleton.setAttribute('role', 'status');
        skeleton.setAttribute('aria-label', 'Loading content');
        skeleton.innerHTML = '<span class="pm-skeleton-line"></span><span class="pm-skeleton-line"></span><span class="pm-skeleton-card"></span><span class="pm-skeleton-card"></span>';
        main.appendChild(skeleton);
      }, 180);

      // El clic ya vino de un elemento con etiqueta previa de carga
      // Avisar que se irá a otra sección (limpieza de timers/subscripciones)
      document.dispatchEvent(new CustomEvent("spa:beforeNavigate", { detail: { url, filterUpdate } }));

      return fetch(full, { signal: controller.signal, headers: { "X-Requested-With": "XMLHttpRequest" } })
        .then(r => {
          if (!r.ok) throw new Error("HTTP " + r.status);
          return r.json();
        })
        .then(async data => {
          if (controller.signal.aborted || this.requestController !== controller) return;
          if (typeof data.html !== "string") throw new Error("Invalid page response");
          await this.syncStyles(data.cssVersion);
          if (controller.signal.aborted || this.requestController !== controller) return;
          if (data.palette) {
            const paletteVars = {
              primary: '--primary', primaryDark: '--primary-dark', button: '--button-primary',
              buttonDark: '--button-primary-dark', buttonOn: '--button-on',
              accent: '--purple', panel: '--bg'
            };
            Object.entries(paletteVars).forEach(([key, property]) => {
              if (/^#[0-9a-f]{6}$/i.test(data.palette[key] || '')) {
                document.documentElement.style.setProperty(property, data.palette[key]);
              }
            });
          }
          main.innerHTML = data.html || "";
          this.runScripts(data.html || "");
          this.rebind();
          this.setActive(data.page);
          document.title = (data.title ? data.title + " | " : (data.page ? (data.page.charAt(0).toUpperCase() + data.page.slice(1)) + " | " : "")) + (window.__APP_NAME__ || "Performance Manager");
          if (push) history.pushState({ spa: true, url, preserveScroll }, "", url);
          // Disparar evento para que módulos con lógica propia reaccionen
          document.dispatchEvent(new CustomEvent("spa:loaded", { detail: { page: data.page, url } }));
          // Al cambiar de sección SPA, ir siempre al tope del contenido nuevo.
          // (Antes se preservaba la posición de scroll, lo que al pasar a una
          // página más corta dejaba la vista "abajo" y parecía que convivían
          // datos de la sección anterior.)
          if (preserveScroll) {
            const focusTarget = focusedId ? document.getElementById(focusedId) : Array.from(main.querySelectorAll('form[data-live-filter] [name]')).find(field => field.name === focusedName);
            focusTarget?.focus({ preventScroll: true });
            if (selection && focusTarget?.setSelectionRange) focusTarget.setSelectionRange(...selection);
          }
          window.scrollTo(preserveScroll ? { ...scrollPosition, behavior: "instant" } : { top: 0, behavior: "auto" });
          return data;
        })
        .catch(err => {
          if (err.name === "AbortError" || this.requestController !== controller) return;
          console.error("SPA load error:", err);
          if (filterUpdate) {
            let notice = main.querySelector(".filter-update-error");
            if (!notice) {
              notice = document.createElement("p");
              notice.className = "filter-update-error";
              notice.setAttribute("role", "alert");
              main.querySelector("form[data-live-filter], .work-view-filter")?.appendChild(notice);
            }
            notice.textContent = "No se pudo actualizar el filtro. Conservamos los resultados anteriores; vuelve a intentarlo.";
            return;
          }
          // Fallback: navegación normal
          window.location.href = url;
        }).finally(() => {
          if (skeletonTimer) clearTimeout(skeletonTimer);
          skeleton?.remove();
          if (this.requestController === controller) {
            main.removeAttribute("aria-busy");
            document.dispatchEvent(new CustomEvent("spa:loadEnd", { detail: { url, filterUpdate } }));
          }
        });
    },

    setActive(page) {
      document.querySelectorAll(".sidebar-link").forEach(a => {
        const href = a.getAttribute("href") || "";
        const base = href.split("?")[0].replace(/\.php$/, "");
        a.classList.toggle("active", !!page && base === page);
      });
    }
  };
  window.__SPA__ = SPA;

  // Filtros de trabajo: respuesta inmediata y sin salto al inicio.
  let filterTimer;
  document.addEventListener('spa:beforeNavigate', () => clearTimeout(filterTimer));
  function updateWorkFilter(form) {
    clearTimeout(filterTimer);
    if (!form.isConnected || !form.checkValidity()) return;
    const url = new URL(form.getAttribute("action") || window.location.href, window.location.href);
    url.hash = "";
    url.search = new URLSearchParams(new FormData(form)).toString();
    if (!history.state?.spa) history.replaceState({ spa: true, url: window.location.href, preserveScroll: true }, "", window.location.href);
    SPA.loadPage(url.pathname + url.search, { preserveScroll: true, filterUpdate: true });
  }
  document.addEventListener("submit", (event) => {
    const form = event.target.closest("form[data-live-filter], form.work-view-filter");
    if (!form || !SPA.getMain()) return;
    event.preventDefault();
    updateWorkFilter(form);
  });
  document.addEventListener("change", (event) => {
    const form = event.target.closest("form[data-live-filter], form.work-view-filter");
    if (form && event.target.matches('select, input[type="checkbox"], input[type="radio"], input[type="date"]') && SPA.getMain()) updateWorkFilter(form);
  });
  document.addEventListener('input', (event) => {
    const form = event.target.closest('form[data-live-filter]');
    if (!form || !SPA.getMain() || !event.target.matches('input[type="text"], input[type="search"], input[type="number"], input:not([type])')) return;
    clearTimeout(filterTimer);
    SPA.requestController?.abort();
    if (!event.isComposing) filterTimer = setTimeout(() => updateWorkFilter(form), 400);
  });
  document.addEventListener('compositionend', (event) => {
    const form = event.target.closest('form[data-live-filter]');
    if (form) { clearTimeout(filterTimer); filterTimer = setTimeout(() => updateWorkFilter(form), 400); }
  });

  // Instalar el manejador de clics (delegado) para la navegación SPA.
  document.addEventListener("click", (e) => {
    const a = e.target.closest("a[href]");
    if (!a) return;
    const href = a.getAttribute("href");
    if (!SPA.isSpaHref(href)) return;
    // No interceptar si se pide otra pestaña/ventana
    if (a.target && a.target !== "_self") return;
    if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
    e.preventDefault();
    SPA.loadPage(href);
  });

  // Delegar cierre de modal al hacer clic en el overlay (para contenido inyectado)
  document.addEventListener("click", (e) => {
    const overlay = e.target.closest(".modal-overlay");
    if (overlay && e.target === overlay) overlay.classList.remove("open");
  });

  // Delegar tabs (competencies / reports) para contenido inyectado
  document.addEventListener("click", (e) => {
    const tab = e.target.closest(".competency-tabs .tab");
    if (!tab) return;
    const group = tab.closest(".competency-tabs");
    group.querySelectorAll(".tab").forEach(t => t.classList.remove("active"));
    tab.classList.add("active");
    const tabId = tab.dataset.tab;
    document.querySelectorAll(".tab-content").forEach(c => {
      c.classList.toggle("active", c.id === `tab-${tabId}`);
    });
  });

  // Delegar botones reset-on-open para contenido inyectado
  document.addEventListener("click", (e) => {
    const btn = e.target.closest("[data-reset-on-open]");
    if (!btn) return;
    const modalId = btn.getAttribute("data-reset-on-open");
    const modal = document.getElementById(modalId);
    if (!modal) return;
    const actionInput = modal.querySelector('input[name="action"]');
    if (actionInput) actionInput.value = "create";
    const idInput = modal.querySelector('input[name="id"]');
    if (idInput) idInput.value = "";
    const title = modal.querySelector(".modal-header h2");
    if (title && title.dataset.createTitle) title.textContent = title.dataset.createTitle;
    modal.querySelector("form") && modal.querySelector("form").reset();
  });

  // La delegación también funciona al abrir Configuración mediante navegación SPA.
  function updateMethodologyPreview(event) {
    const field = event.target;
    const section = field.closest('#metodologia');
    const form = field.closest('form');
    if (!section || !form || field.type === 'hidden') return;
    const sum = form.querySelector('[data-scoring-sum]');
    if (sum) {
      const total = ['weight_tasks', 'weight_objectives', 'weight_deliverables']
        .reduce((value, name) => value + (Number(form.elements[name].value) || 0), 0);
      sum.textContent = total.toLocaleString(window.APP_LOCALE || 'en', {minimumFractionDigits: 1, maximumFractionDigits: 1}) + '%';
      return;
    }
    const policyField = form.querySelector('select[name="punctuality_policy"]');
    if (!policyField) return;
    const summary = section.querySelector('[data-policy-summary]');
    const preview = section.querySelector('[data-policy-preview]');
    const language = window.APP_LOCALE || 'en';
    preview.hidden = false;
    if (!form.checkValidity()) {
      summary.textContent = language === 'en' ? 'Complete the values within the indicated limits to update the preview.' : language === 'fr' ? 'Saisissez des valeurs dans les limites indiquées pour actualiser l’aperçu.' : 'Completa los valores dentro de los límites indicados para actualizar la vista previa.';
      return;
    }
    const policy = policyField.value;
    const number = name => Number(form.elements[name].value).toLocaleString(language);
    summary.textContent = language === 'en' ? (
      policy === 'sin_penalizacion' ? 'No penalty: punctuality is not scored and its weight is shared among the other criteria.'
      : policy === 'binaria' ? `Binary: 100 points within the deadline and grace period; 0 afterward. Grace period: ${number('punctuality_grace_days')} days.`
      : `Proportional: deduct ${number('punctuality_step_points')} points per late day after ${number('punctuality_grace_days')} grace days, starting from 100. Minimum: ${number('punctuality_min')} points.`
    ) : language === 'fr' ? (
      policy === 'sin_penalizacion' ? 'Sans pénalité : la ponctualité n’est pas notée et son poids est réparti entre les autres critères.'
      : policy === 'binaria' ? `Binaire : 100 points dans le délai et la période de grâce ; 0 ensuite. Grâce : ${number('punctuality_grace_days')} jours.`
      : `Proportionnel : déduire ${number('punctuality_step_points')} points par jour de retard après ${number('punctuality_grace_days')} jours de grâce, à partir de 100. Minimum : ${number('punctuality_min')} points.`
    ) : policy === 'sin_penalizacion'
      ? 'Sin penalización: la puntualidad no se califica y su peso se reparte entre los otros criterios.'
      : policy === 'binaria'
        ? `Binaria: 100 puntos dentro del plazo y la tolerancia; 0 puntos al superarlos. Tolerancia: ${number('punctuality_grace_days')} días.`
        : `Proporcional: desde 100 puntos se descuentan ${number('punctuality_step_points')} puntos por día de demora, después de ${number('punctuality_grace_days')} días de tolerancia. Mínimo: ${number('punctuality_min')} puntos.`;
    const cells = [...section.querySelectorAll('[data-rubric-weight]')];
    const applicable = cell => policy !== 'sin_penalizacion' || cell.dataset.rubricWeight !== 'punctuality';
    const total = cells.reduce((sum, cell) => sum + (applicable(cell) ? Number(cell.dataset.baseWeight) : 0), 0);
    cells.forEach(cell => {
      const weight = applicable(cell) && total ? Number(cell.dataset.baseWeight) / total * 100 : 0;
      cell.textContent = weight.toLocaleString(window.APP_LOCALE || 'en', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' %';
    });
    section.querySelector('[data-punctuality-method]').textContent = policy === 'sin_penalizacion'
      ? (language === 'en' ? 'Not applicable (weight redistributed)' : language === 'fr' ? 'Sans objet (poids redistribué)' : 'No aplica (peso redistribuido)')
      : (language === 'en' ? 'Automatic (based on deadline and policy)' : language === 'fr' ? 'Automatique (selon le délai et la politique)' : 'Automática (según plazo y política)');
  }
  document.addEventListener('input', updateMethodologyPreview);
  document.addEventListener('change', updateMethodologyPreview);
  document.addEventListener('pm:language-changed', () => {
    const field = document.querySelector('#metodologia select[name="punctuality_policy"]');
    if (field) updateMethodologyPreview({ target: field });
    const weights = document.querySelector('#metodologia [data-scoring-sum]')?.closest('form')?.querySelector('input[name="weight_tasks"]');
    if (weights) updateMethodologyPreview({target:weights});
    if (document.getElementById('reviewForm')) window.updateReviewPreview?.();
    if (document.getElementById('evalScoreValue')?.value) window.evalPreview?.();
  });

  // Botones volver/adelante del navegador con el historial SPA
  window.addEventListener("popstate", (e) => {
    if (e.state && e.state.spa) {
      e.preventDefault();
      SPA.loadPage(e.state.url, { push: false, preserveScroll: !!e.state.preserveScroll });
    } else if (window.location.hash) {
      // navegación normal con hash: dejar que el navegador maneje
    }
  });

  // Acciones del sistema vía POST autenticado (logout, cambiar de cuenta,
  // marcar notificaciones leídas). Los enlaces usan data-post-action="ruta".
  document.addEventListener("click", (e) => {
    const link = e.target.closest("[data-post-action]");
    if (!link) return;
    e.preventDefault();
    const action = link.getAttribute("data-post-action");
    const body = new FormData();
    body.append("csrf_token", window.CSRF_TOKEN || "");
    fetch(action, {
      method: "POST",
      body,
      headers: { "X-Requested-With": "XMLHttpRequest" },
    })
      .then(() => { window.location.href = link.getAttribute("data-post-dest") || action; })
      .catch(() => { window.location.href = link.getAttribute("data-post-dest") || action; });
  });

});
