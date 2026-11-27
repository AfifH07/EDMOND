/* EGMS Owner UI v4 — compact internal dashboards only.
 * Progressive enhancement: if JS is unavailable every KPI/report/filter stays visible.
 * No fetch, SQL, route, form action, permission or transaction changes.
 */
(() => {
  const init = () => {
    const shell = document.querySelector('.egmsm-owner-subpage');
    if (!shell) return;
    const main = shell.querySelector(':scope > .egmsm-main');
    if (!main) return;

    // Existing cross-module navigation stays available, but no longer uses
    // an entire scrolling row on every screen.
    const nav = main.querySelector('.egmsm-role-nav');
    if (nav && !nav.closest('details')) {
      const toggle = document.createElement('details');
      toggle.className = 'egmsm-compact-related';
      const heading = document.createElement('summary');
      heading.textContent = 'Menu terkait';
      const active = nav.querySelector('a.active');
      if (active) {
        const activeText = document.createElement('span');
        activeText.textContent = active.textContent.trim();
        heading.appendChild(activeText);
      }
      nav.parentNode.insertBefore(toggle, nav);
      toggle.appendChild(heading);
      toggle.appendChild(nav);
    }

    // Dashboard summaries: retain all values, prioritize four relevant KPIs,
    // and keep remaining values in an accessible disclosure.
    const compactGrid = (selector, visibleIndices) => {
      const grid = main.querySelector(selector);
      if (!grid || grid.dataset.egmsCompact === '1') return;
      const cards = [...grid.children].filter(el => el.matches('article,div'));
      if (cards.length <= 4) return;
      const prioritized = visibleIndices.map(index => cards[index]).filter(Boolean);
      const remainder = cards.filter(el => !prioritized.includes(el));
      if (prioritized.length !== 4 || !remainder.length) return;
      grid.dataset.egmsCompact = '1';
      grid.replaceChildren(...prioritized);
      const disclosure = document.createElement('details');
      disclosure.className = 'egmsm-compact-more-kpis';
      const summary = document.createElement('summary');
      summary.textContent = `Lihat ${remainder.length} indikator lainnya`;
      const content = document.createElement('div');
      content.className = 'egmsm-compact-extra-grid';
      content.append(...remainder);
      disclosure.append(summary, content);
      grid.after(disclosure);
    };

    if (main.matches('.egmsm-inventory-main.egmsm-resource-dashboard')) {
      compactGrid('.egmsm-resource-kpis', [0, 2, 1, 3]);
    } else if (main.matches('.egmsm-purchase-dashboard')) {
      // Pembelian: debt and supplier due dates should never be hidden by default.
      compactGrid('.egmsm-resource-kpis', [2, 4, 5, 3]);
    } else if (main.matches('.egmsm-returns-main')) {
      // Garansi: actively expiring and pending decisions are owner priorities.
      compactGrid('.egmsm-returns-kpis', [0, 1, 3, 8]);
    } else if (main.matches('.egmsm-owner-report')) {
      compactGrid('.egms-report-summary', [0, 1, 2, 5]); // Keep debt visible; profit details remain accessible
    }

    if (main.matches('.egmsm-ops-dashboard')) {
      // Retain GET filter values in the original form. Collapsing must not
      // remove field names from submission or erase applied filters.
      const form = main.querySelector('.egmsm-ops-filter-form');
      const grid = form?.querySelector('.egmsm-ops-filter-grid');
      if (form && grid && !grid.closest('details')) {
        const filterDisclosure = document.createElement('details');
        filterDisclosure.className = 'egmsm-compact-advanced-filters';
        const summary = document.createElement('summary');
        summary.textContent = 'Filter lanjutan';
        filterDisclosure.append(summary);
        grid.parentNode.insertBefore(filterDisclosure, grid);
        filterDisclosure.append(grid);
        const params = new URLSearchParams(window.location.search);
        filterDisclosure.open = Boolean(
          (params.get('work_type') && params.get('work_type') !== 'all') ||
          (params.get('category') && params.get('category') !== 'all') ||
          (params.get('sort') && params.get('sort') !== 'priority') ||
          params.get('technician') || params.get('workshop') || params.get('period')
        );
      }
    }

    if (main.matches('.egmsm-owner-report')) {
      // Long report sections are still complete and printable; they are only
      // collapsed on small-screen reading. Anchor links reopen sections.
      const groups = [
        ['egms-report-profit', 'Rincian Pendapatan & Laba'],
        ['egms-report-trend', 'Tren Tagihan & Arus Kas'],
        ['egms-report-ranking', 'Pelanggan & Pekerjaan'],
        ['egms-report-team', 'Tim & Layanan'],
        ['egms-report-debt', 'Piutang & Utang']
      ];
      groups.forEach(([id, label]) => {
        const node = main.querySelector('#' + id);
        if (!node || node.closest('.egmsm-compact-report-group')) return;
        const disclosure = document.createElement('details');
        disclosure.className = 'egmsm-compact-report-group';
        const heading = document.createElement('summary');
        heading.textContent = label;
        node.parentNode.insertBefore(disclosure, node);
        disclosure.append(heading, node);
      });
      const showAnchor = () => {
        const id = (window.location.hash || '').replace(/^#/, '');
        if (!id || !id.startsWith('egms-report-')) return;
        const target = document.getElementById(id);
        const parent = target?.closest('.egmsm-compact-report-group');
        if (parent) parent.open = true;
      };
      main.querySelectorAll('.egms-report-jump a[href^="#egms-report-"]').forEach(link => {
        link.addEventListener('click', () => {
          const target = document.getElementById(link.hash.slice(1));
          const parent = target?.closest('.egmsm-compact-report-group');
          if (parent) parent.open = true;
        });
      });
      window.addEventListener('hashchange', showAnchor);
      showAnchor();

      // Owner v5.9.6: three focused report tabs. Existing report markup,
      // drilldown links, query filters, full figures and CSV/PDF paths stay intact.
      const oldJump = main.querySelector('.egms-report-jump');
      const sourceSummary = main.querySelector('#egms-report-summary');
      if (oldJump && sourceSummary && !main.querySelector('.egms-v596-tabs')) {
        const groupsById = Object.fromEntries(
          [...main.querySelectorAll('.egmsm-compact-report-group')].map(group => {
            const id = group.querySelector('[id^="egms-report-"]')?.id;
            return [id, group];
          }).filter(([id]) => id)
        );
        const tabs = document.createElement('nav');
        tabs.className = 'egms-v596-tabs';
        tabs.setAttribute('aria-label', 'Kategori laporan');
        const tabInfo = [
          ['summary', 'Ringkasan'],
          ['operations', 'Operasional'],
          ['cash', 'Kas & Piutang']
        ];
        const panels = {};
        for (const [key, label] of tabInfo) {
          const button = document.createElement('button');
          button.type = 'button';
          button.textContent = label;
          button.dataset.egmsTab = key;
          button.setAttribute('aria-controls', 'egms-v596-' + key);
          tabs.append(button);
          const panel = document.createElement('section');
          panel.id = 'egms-v596-' + key;
          panel.className = 'egms-v596-panel';
          panel.setAttribute('aria-label', label);
          panels[key] = panel;
        }
        oldJump.before(tabs);
        tabs.after(...Object.values(panels));
        oldJump.remove();
        const add = (key, node) => { if (node) panels[key].append(node); };
        add('summary', sourceSummary);
        add('summary', main.querySelector('.egmsm-compact-more-kpis'));
        add('summary', groupsById['egms-report-profit']);
        // Separate the existing operations card from the finance breakdown.
        // This does not duplicate or recalculate any reported number.
        const operationsCard = groupsById['egms-report-profit']?.querySelector('.egms-report-grid > .egms-report-card:nth-child(2)');
        add('operations', operationsCard);
        add('operations', groupsById['egms-report-ranking']);
        add('operations', groupsById['egms-report-team']);
        add('cash', groupsById['egms-report-trend']);
        add('cash', groupsById['egms-report-debt']);
        add('cash', main.querySelector('.egms-report-methods')?.closest('.egms-report-card'));
        add('cash', main.querySelector('.egms-report-note'));

        // Helpful context that remains consistent with the report period.
        const opsHint = document.createElement('p');
        opsHint.className = 'egms-v596-hint';
        opsHint.textContent = 'Pelanggan terbesar, pekerjaan, teknisi, dan layanan. Ketuk item untuk membuka PKB terkait.';
        panels.operations.prepend(opsHint);
        const cashHint = document.createElement('p');
        cashHint.className = 'egms-v596-hint';
        cashHint.textContent = 'Tren kas, tagihan pelanggan dan utang supplier. Ketuk nota untuk melihat transaksi.';
        panels.cash.prepend(cashHint);

        function openTab(key, focus = false) {
          if (!panels[key]) key = 'summary';
          tabs.querySelectorAll('button').forEach(button => {
            const selected = button.dataset.egmsTab === key;
            button.classList.toggle('is-current', selected);
            button.setAttribute('aria-current', selected ? 'page' : 'false');
          });
          for (const [name, panel] of Object.entries(panels)) panel.hidden = name !== key;
          if (focus) panels[key].scrollIntoView({block:'start',behavior:'smooth'});
        }
        tabs.addEventListener('click', event => {
          const button = event.target.closest('button[data-egms-tab]');
          if (button) openTab(button.dataset.egmsTab);
        });
        const tabForHash = () => {
          const id = decodeURIComponent((window.location.hash || '').slice(1));
          if (id.startsWith('egms-report-')) {
            const anchor = document.getElementById(id);
            if (anchor) {
              const panel = anchor.closest('.egms-v596-panel');
              const key = Object.entries(panels).find(([, node]) => node === panel)?.[0];
              if (key) {
                openTab(key);
                anchor.closest('details')?.setAttribute('open','');
                return;
              }
            }
          }
          openTab('summary');
        };
        window.addEventListener('hashchange', tabForHash);
        tabForHash();

        // The browser print dialog must show all three tabs, even if folded.
        let previousTab = 'summary';
        window.addEventListener('beforeprint', () => {
          previousTab = tabs.querySelector('.is-current')?.dataset.egmsTab || 'summary';
          Object.values(panels).forEach(panel => { panel.hidden = false; });
        });
        window.addEventListener('afterprint', () => openTab(previousTab));
      }
    }

    // Operational dashboards show a short preview of records on phones.
    // Full records, all edit/payment actions, and applied search results stay
    // available; there is deliberately no truncation of server data.
    if (window.matchMedia('(max-width: 600px)').matches) {
      const params = new URLSearchParams(window.location.search);
      const isFiltering = Boolean(
        params.get('q') || params.get('work_type') && params.get('work_type') !== 'all' ||
        params.get('category') && params.get('category') !== 'all' ||
        params.get('technician') || params.get('sort') && params.get('sort') !== 'priority' ||
        params.get('view') && params.get('view') !== 'active' ||
        params.get('filter') && params.get('filter') !== 'all' ||
        params.get('status') && params.get('status') !== 'all'
      );
      const lists = [
        ['.egmsm-ops-dashboard .egmsm-job-list', '.egmsm-job-card'],
        ['.egmsm-cashier-main .egmsm-cashier-list', '.egmsm-invoice-card'],
        ['.egmsm-inventory-main.egmsm-resource-dashboard .egmsm-stock-list', '.egmsm-stock-card'],
        ['.egmsm-purchase-dashboard .egmsm-purchase-list', '.egmsm-purchase-card'],
        ['.egmsm-supplier-dashboard .egmsm-stock-list', '.egmsm-supplier-card'],
        ['.egmsm-returns-main .egmsm-returns-list', '.egmsm-return-card']
      ];
      if (!isFiltering) lists.forEach(([parentSelector, rowSelector]) => {
        const list = main.querySelector(parentSelector);
        if (!list || list.dataset.egmsCompactList === '1') return;
        const rows = [...list.querySelectorAll(':scope > ' + rowSelector)];
        if (rows.length <= 3) return;
        list.dataset.egmsCompactList = '1';
        const hiddenRows = rows.slice(3);
        hiddenRows.forEach(row => row.classList.add('egmsm-compact-hidden-row'));
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'egmsm-compact-showmore';
        button.setAttribute('aria-expanded','false');
        button.textContent = `Lihat ${hiddenRows.length} data lainnya ↓`;
        list.after(button);
        button.addEventListener('click', () => {
          const open = button.getAttribute('aria-expanded') !== 'true';
          hiddenRows.forEach(row => row.classList.toggle('egmsm-compact-hidden-row',!open));
          button.setAttribute('aria-expanded', String(open));
          button.textContent = open ? 'Ringkas daftar ↑' : `Lihat ${hiddenRows.length} data lainnya ↓`;
        });
      });
    }

    // Print must include all KPIs and all detailed report sections, even if
    // the owner left them folded on screen. Restore exact states afterward.
    let previousOpen = [];
    window.addEventListener('beforeprint', () => {
      previousOpen = [...main.querySelectorAll('.egmsm-compact-more-kpis, .egmsm-compact-report-group')]
        .map(el => [el, el.open]);
      previousOpen.forEach(([el]) => { el.open = true; });
    });
    window.addEventListener('afterprint', () => {
      previousOpen.forEach(([el, state]) => { if (el.isConnected) el.open = state; });
      previousOpen = [];
    });
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, {once:true});
  else init();
})();


/* EGMS v5.9.5 — replace overlapping third-party Menu Utama pill on Owner pages.
   Owners still have the original five-item bottom navigation. */
(() => {
  const init = () => {
    const shell = document.querySelector('.egmsm-owner-unified');
    const bottomNav = shell?.querySelector('.egmsm-owner-bottom-nav');
    if (!shell || !bottomNav || document.getElementById('egms-v595-mini-menu')) return;
    const homeLink = bottomNav.querySelector('a[href*="screen=owner"]') || bottomNav.querySelector('a');
    if (!homeLink) return;
    const menuUrl = new URL(homeLink.href, window.location.href);
    menuUrl.searchParams.set('show_menu', '1');
    menuUrl.hash = 'egms-owner-menu';
    const shortcut = document.createElement('a');
    shortcut.id = 'egms-v595-mini-menu';
    shortcut.className = 'egms-v595-mini-menu';
    shortcut.href = menuUrl.href;
    shortcut.setAttribute('aria-label', 'Menu Utama');
    shortcut.title = 'Menu Utama';
    shortcut.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>';
    shortcut.addEventListener('click', event => {
      if (!shell.classList.contains('egmsm-owner-home')) return;
      const toggle = bottomNav.querySelector('[data-egms-owner-menu-toggle]');
      if (!toggle) return;
      event.preventDefault();
      const extra = document.getElementById('egms-owner-extra');
      if (extra && !extra.hidden) {
        document.getElementById('egms-owner-menu')?.scrollIntoView({behavior:'smooth',block:'start'});
      } else {
        toggle.click();
      }
    });
    shell.appendChild(shortcut);

    // The old floating pill is generated outside this plugin on some sites.
    // Only suppress an overlapping fixed-position control labelled Menu Utama;
    // don't touch headings or the genuine Owner navigation links.
    const hideLegacy = () => {
      document.querySelectorAll('a,button,[role="button"]').forEach(el => {
        if (el === shortcut || el.classList.contains('egms-v595-hidden-legacy-menu') ||
            el.closest('.egmsm-owner-bottom-nav, .egmsm-owner-menu-wrap')) return;
        const label = (el.textContent || '').replace(/[⌂⌁🏠]/gu,'').replace(/\s+/g,' ').trim().toLowerCase();
        if (label !== 'menu utama') return;
        let fixed = null;
        for (let node = el; node && node !== document.body; node = node.parentElement) {
          if (getComputedStyle(node).position === 'fixed') { fixed = node; break; }
        }
        if (!fixed) return; // A normal in-flow link is not the reported issue.
        const buttons = fixed.querySelectorAll('a,button,[role="button"]');
        const target = buttons.length === 1 ? fixed : el;
        target.classList.add('egms-v595-hidden-legacy-menu');
      });
    };
    hideLegacy();
    // Some themes add a floating link after scripts load.
    const observer = new MutationObserver(hideLegacy);
    observer.observe(document.body, {childList:true,subtree:true});
    window.addEventListener('pagehide', () => observer.disconnect(), {once:true});
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded',init,{once:true});
  else init();
})();
