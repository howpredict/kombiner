/* ==========================================================================
   Фермерский рынок.66 — логика сайта
   Без библиотек и сборки: обычный JS. Данные берутся из data.js
   ========================================================================== */

(function () {
  'use strict';

  var S = window.SITE || {};
  var C = S.contacts || {};
  var MIN_W = (S.wholesale && S.wholesale.minWeight) || 10;
  var PRODUCTS = (S.products || []).slice();

  var $  = function (sel, root) { return (root || document).querySelector(sel); };
  var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };

  var esc = function (s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  };

  var fmt = function (n) {
    if (n == null || n === '') return null;
    return new Intl.NumberFormat('ru-RU').format(n);
  };

  var mode = 'retail';
  try { if (localStorage.getItem('fr66:mode') === 'opt') mode = 'opt'; } catch (e) {}

  /* ------------------------------------------------------------------ */
  /*  1. Контакты из data.js                                             */
  /* ------------------------------------------------------------------ */

  function applyContacts() {
    if (C.phone) {
      var tel = 'tel:' + (C.phoneHref || C.phone).replace(/[^+\d]/g, '');

      var headPhone = $('#headerPhone');
      if (headPhone) {
        headPhone.textContent = C.phone;
        headPhone.setAttribute('href', tel);
      }

      var phoneCard = $('#contactPhone');
      if (phoneCard) {
        phoneCard.setAttribute('href', tel);
        var cp = $('.contact__value', phoneCard);
        if (cp) cp.textContent = C.phone;
      }
    }

    if (C.telegram) {
      ['#contactTg', '#btnTg'].forEach(function (sel) {
        var el = $(sel); if (el) el.setAttribute('href', C.telegram);
      });
      var n = $('#contactTgName');
      if (n) n.textContent = C.telegramName || 'Telegram';
    }

    if (C.max) {
      ['#contactMax', '#btnMax'].forEach(function (sel) {
        var el = $(sel); if (el) el.setAttribute('href', C.max);
      });
      var n2 = $('#contactMaxName');
      if (n2) n2.textContent = C.maxName || 'MAX';
    }

    if (C.hours) { var h = $('#contactHours'); if (h) h.textContent = C.hours; }
    if (C.city)  { var ct = $('#contactCity'); if (ct) ct.textContent = C.city; }
    if (C.addressNote) { var ad = $('#contactAddress'); if (ad) ad.textContent = C.addressNote; }

    var y = $('#year');
    if (y) y.textContent = new Date().getFullYear();
  }

  /* ------------------------------------------------------------------ */
  /*  2. Демо-плашка                                                     */
  /* ------------------------------------------------------------------ */

  function applyDemo() {
    if (!S.demoMode) return;
    var bar = $('#demoBar');
    if (!bar) return;
    var key = 'fr66:demo-hidden';
    try { if (sessionStorage.getItem(key) === '1') return; } catch (e) {}
    bar.hidden = false;
    bar.insertAdjacentHTML('beforeend',
      '<button class="demo-bar__x" type="button" aria-label="Скрыть">×</button>');

    var sync = function () {
      document.body.style.paddingBottom = bar.hidden ? '' : bar.offsetHeight + 'px';
    };
    sync();
    window.addEventListener('resize', sync);

    bar.addEventListener('click', function (e) {
      if (!e.target.classList.contains('demo-bar__x')) return;
      bar.hidden = true;
      try { sessionStorage.setItem(key, '1'); } catch (err) {}
      sync();
    });
  }

  /* ------------------------------------------------------------------ */
  /*  3. Каталог                                                         */
  /* ------------------------------------------------------------------ */

  function priceOf(p) {
    return mode === 'opt' ? p.opt : p.retail;
  }

  function cardHTML(p) {
    var photo = p.photo || p.id;
    var badge = p.badge
      ? '<span class="card__badge' + (p.badge === 'Новинка' ? ' card__badge--new' : '') + '">' + esc(p.badge) + '</span>'
      : '';
    var off = p.available === false;

    return '' +
      '<article class="card reveal' + (off ? ' is-unavailable' : '') + '" data-id="' + esc(p.id) + '">' +
        '<div class="card__media" data-open>' + badge +
          '<img class="card__img" src="images/' + esc(photo) + '.jpg" alt="' + esc(p.name) + '"' +
          ' loading="lazy" decoding="async" width="1200" height="900"' +
          ' onerror="this.onerror=function(){this.onerror=null;this.src=\'images/ph-default.svg\'};this.src=\'images/ph-' + esc(photo) + '.svg\'">' +
        '</div>' +
        '<div class="card__body">' +
          '<h3 class="card__name">' + esc(p.name) + '</h3>' +
          '<p class="card__short">' + esc(p.short || '') + '</p>' +
          '<p class="card__desc">' + esc(p.desc || '') + '</p>' +
          '<div class="card__foot">' +
            '<div>' +
              '<div class="card__price"><span class="js-main">—</span><small></small></div>' +
              '<div class="card__alt js-alt"></div>' +
            '</div>' +
            '<button class="card__cta" type="button" data-open>' + (off ? 'Уточнить' : 'Заказать') + '</button>' +
          '</div>' +
        '</div>' +
      '</article>';
  }

  function renderProducts() {
    var grid = $('#productGrid');
    if (!grid) return;
    if (!PRODUCTS.length) {
      grid.innerHTML = '<p class="catalog-note">Ассортимент обновляется.</p>';
      return;
    }
    grid.innerHTML = PRODUCTS.map(cardHTML).join('');
    var stat = $('#statProducts');
    if (stat) stat.textContent = PRODUCTS.length;
  }

  function paintPrices() {
    var minW = MIN_W;
    $$('.card').forEach(function (card) {
      var p = PRODUCTS.filter(function (x) { return x.id === card.dataset.id; })[0];
      if (!p) return;

      var mainEl = $('.js-main', card);
      var unitEl = $('.card__price small', card);
      var altEl  = $('.js-alt', card);
      var unit   = p.unit || 'кг';
      var price  = priceOf(p);
      var other  = mode === 'opt' ? p.retail : p.opt;

      mainEl.textContent = price == null ? 'по запросу' : fmt(price);
      unitEl.textContent = price == null ? '' : '₽/' + unit;

      if (p.available === false) {
        altEl.innerHTML = 'Нет в наличии — уточните';
      } else if (mode === 'opt') {
        altEl.innerHTML = 'Розница: <b>' + (other == null ? '—' : fmt(other) + ' ₽') + '</b>';
      } else {
        altEl.innerHTML = other == null ? '' :
          'Опт: <b>' + fmt(other) + ' ₽</b> · от ' + minW + ' ' + unit;
      }
    });

    var hint = $('#priceHint');
    if (hint) {
      hint.textContent = mode === 'opt'
        ? 'Оптовые цены: действуют при заказе от ' + minW + ' кг по одной позиции (см. «Опт»).'
        : 'Розничные цены за 1 ' + ((PRODUCTS[0] && PRODUCTS[0].unit) || 'кг') +
          '. Оптовая цена — при заказе от ' + minW + ' кг по позиции.';
    }

    $$('.switch__btn').forEach(function (b) {
      var on = b.dataset.mode === mode;
      b.classList.toggle('is-active', on);
      b.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
  }

  function initSwitch() {
    $$('.switch__btn').forEach(function (b) {
      b.addEventListener('click', function () {
        if (b.dataset.mode === mode) return;
        mode = b.dataset.mode;
        try { localStorage.setItem('fr66:mode', mode); } catch (e) {}
        paintPrices();
      });
    });
  }

  /* ------------------------------------------------------------------ */
  /*  4. Диалог заказа                                                   */
  /* ------------------------------------------------------------------ */

  var dialog   = $('#orderDialog');
  var selProd  = $('#fProduct');
  var selMode  = $('#fMode');
  var inQty    = $('#fQty');
  var inName   = $('#fName');
  var inPhone  = $('#fPhone');
  var inCom    = $('#fComment');
  var totalEl  = $('#fTotal');
  var formWrap = $('#orderForm');
  var resWrap  = $('#orderResult');
  var msg      = $('#fMessage');
  var statusEl = $('#copyStatus');

  function fillProductSelect() {
    if (!selProd) return;
    var opts = PRODUCTS.map(function (p) {
      return '<option value="' + esc(p.id) + '">' + esc(p.name) + '</option>';
    }).join('');
    opts += '<option value="__all">Весь ассортимент — нужен прайс</option>';
    selProd.innerHTML = opts;
  }

  function currentProduct() {
    var id = selProd.value;
    if (id === '__all') return null;
    return PRODUCTS.filter(function (p) { return p.id === id; })[0] || null;
  }

  function updateTotal() {
    if (!totalEl) return;
    var p = currentProduct();
    var qty = parseFloat(String(inQty.value).replace(',', '.'));
    if (!p) { totalEl.textContent = 'Запрос оптового прайса по всему ассортименту.'; return; }
    if (!qty || qty <= 0) { totalEl.textContent = ''; return; }

    var price = selMode.value === 'opt' ? p.opt : p.retail;
    if (price == null) { totalEl.textContent = 'Цена по запросу.'; return; }

    var sum = fmt(Math.round(price * qty));
    totalEl.textContent = 'Ориентировочно: ' + sum + ' ₽ · ' + fmt(qty) + ' ' + (p.unit || 'кг') +
      ' × ' + fmt(price) + ' ₽' +
      (selMode.value === 'opt' && qty < MIN_W ? '  (опт — от ' + MIN_W + ' ' + (p.unit || 'кг') + ')' : '');
  }

  function openOrder(opts) {
    opts = opts || {};
    if (!dialog) return;

    if (opts.mode) { mode = opts.mode; paintPrices(); }
    selMode.value = opts.mode || mode;

    if (opts.productId && PRODUCTS.some(function (p) { return p.id === opts.productId; })) {
      selProd.value = opts.productId;
    } else if (opts.wholesale || (opts.mode === 'opt' && !opts.productId)) {
      selProd.value = '__all';
    } else if (PRODUCTS.length) {
      selProd.value = PRODUCTS[0].id;
    }

    var p = currentProduct();
    var isOpt = selMode.value === 'opt';
    inQty.value = p ? (isOpt ? MIN_W : 1) : '';

    formWrap.hidden = false;
    resWrap.hidden = true;
    if (statusEl) statusEl.textContent = '';
    updateTotal();

    if (typeof dialog.showModal === 'function') dialog.showModal();
    else dialog.setAttribute('open', '');
    document.body.classList.add('no-scroll');
  }

  function closeOrder() {
    if (!dialog) return;
    if (typeof dialog.close === 'function') dialog.close();
    else dialog.removeAttribute('open');
    document.body.classList.remove('no-scroll');
  }

  function composeMessage() {
    var p = currentProduct();
    var qty = parseFloat(String(inQty.value).replace(',', '.'));
    var isOpt = selMode.value === 'opt';
    var lines = ['Заказ с сайта «' + (S.brand && S.brand.name ? S.brand.name : 'Фермерский рынок.66') + '»', ''];

    if (!p) {
      lines.push('Нужен оптовый прайс на весь ассортимент.');
    } else {
      var price = isOpt ? p.opt : p.retail;
      var line = '• ' + p.name;
      if (qty) line += ' — ' + fmt(qty) + ' ' + (p.unit || 'кг');
      if (price != null) {
        line += ' × ' + fmt(price) + ' ₽ (' + (isOpt ? 'опт' : 'розница') + ')';
        if (qty) line += ' = ' + fmt(Math.round(price * qty)) + ' ₽';
      } else {
        line += ' — цену уточните';
      }
      lines.push(line);
    }

    var name = inName.value.trim();
    var phone = inPhone.value.trim();
    var comment = inCom.value.trim();
    if (name)    lines.push('', 'Имя: ' + name);
    if (phone)   lines.push('Телефон: ' + phone);
    if (comment) lines.push('Комментарий: ' + comment);
    if (isOpt)   lines.push('', 'Интересует опт (от ' + MIN_W + ' кг по позиции).');

    return lines.join('\n');
  }

  function showResult() {
    msg.value = composeMessage();
    formWrap.hidden = true;
    resWrap.hidden = false;
    var titleEl = $('#orderTitle');
    var subEl = $('.order__sub');
    if (titleEl) titleEl.textContent = 'Заказ готов';
    if (subEl) subEl.textContent = 'Скопируйте текст и отправьте в удобный мессенджер — остальное подтвердим сами.';
    if (statusEl) statusEl.textContent = '';
    if ($('#btnSendTg')) $('#btnSendTg').setAttribute('href', C.telegram || '#');
    if ($('#btnSendMax')) $('#btnSendMax').setAttribute('href', C.max || '#');
    msg.focus();
    msg.setSelectionRange(0, 0);
  }

  function copyText() {
    var text = msg.value;
    var done = function () {
      if (statusEl) statusEl.textContent = 'Текст скопирован. Вставьте его в чат — и мы подтвердим заказ.';
    };

    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done, function () { fallbackCopy(text, done); });
    } else {
      fallbackCopy(text, done);
    }
  }

  function fallbackCopy(text, done) {
    msg.removeAttribute('readonly');
    msg.focus();
    msg.select();
    try { document.execCommand('copy'); done(); }
    catch (e) { if (statusEl) statusEl.textContent = 'Выделите текст и скопируйте вручную (Ctrl+C).'; }
    msg.setAttribute('readonly', 'readonly');
  }

  function initOrder() {
    if (!dialog) return;
    fillProductSelect();

    document.addEventListener('click', function (e) {
      var opener = e.target.closest('[data-order]');
      if (opener) {
        e.preventDefault();
        var kind = opener.getAttribute('data-order');
        openOrder({ mode: kind === 'opt' ? 'opt' : 'retail', wholesale: kind === 'opt' });
        return;
      }
      var cardOpener = e.target.closest('[data-open]');
      if (cardOpener) {
        var card = cardOpener.closest('.card');
        if (card) openOrder({ productId: card.dataset.id, mode: mode });
      }
    });

    [selProd, selMode, inQty].forEach(function (el) {
      if (el) el.addEventListener('input', updateTotal);
      if (el) el.addEventListener('change', updateTotal);
    });

    $('#btnCompose').addEventListener('click', showResult);
    $('#btnBack').addEventListener('click', function () {
      resWrap.hidden = true;
      formWrap.hidden = false;
      var titleEl = $('#orderTitle');
      var subEl = $('.order__sub');
      if (titleEl) titleEl.textContent = 'Соберём заказ';
      if (subEl) subEl.textContent = 'Заполните — и мы подготовим текст, который останется отправить в мессенджер.';
      updateTotal();
    });
    $('#btnCopy').addEventListener('click', copyText);

    ['#btnSendTg', '#btnSendMax'].forEach(function (sel) {
      var el = $(sel);
      if (!el) return;
      el.addEventListener('click', function () { copyText(); });
    });

    dialog.addEventListener('close', function () {
      document.body.classList.remove('no-scroll');
    });
    dialog.addEventListener('click', function (e) {
      if (e.target === dialog) closeOrder();
    });
  }

  /* ------------------------------------------------------------------ */
  /*  5. Шапка, меню, появление блоков                                   */
  /* ------------------------------------------------------------------ */

  function initHeader() {
    var header = $('.site-header');
    var onScroll = function () {
      if (!header) return;
      header.classList.toggle('is-stuck', window.scrollY > 12);
    };
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();

    var burger = $('#burger');
    var nav = $('#nav');
    if (!burger || !nav) return;

    var setOpen = function (open) {
      nav.classList.toggle('is-open', open);
      burger.setAttribute('aria-expanded', open ? 'true' : 'false');
      document.body.classList.toggle('nav-open', open);
    };

    burger.addEventListener('click', function () {
      setOpen(!nav.classList.contains('is-open'));
    });
    nav.addEventListener('click', function (e) {
      if (e.target.tagName === 'A') setOpen(false);
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') setOpen(false);
    });
  }

  function initReveal() {
    var items = $$('.reveal');
    if (!items.length) return;
    if (!('IntersectionObserver' in window)) {
      items.forEach(function (el) { el.classList.add('is-in'); });
      return;
    }
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        entry.target.classList.add('is-in');
        io.unobserve(entry.target);
      });
    }, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 });
    items.forEach(function (el) { io.observe(el); });
  }

  /* ------------------------------------------------------------------ */
  /*  6. Микроразметка для поисковиков                                   */
  /* ------------------------------------------------------------------ */

  function applyStructuredData() {
    var tag = document.querySelector('script[type="application/ld+json"]');
    if (!tag || !S.brand) return;
    var data = {
      '@context': 'https://schema.org',
      '@type': 'Store',
      name: S.brand.name,
      description: 'Мясная продукция: говядина, свинина, баранина, птица, домашние полуфабрикаты и колбасы. Розница и опт. Более 30 лет на рынке.',
      address: {
        '@type': 'PostalAddress',
        addressLocality: (C.city || 'Екатеринбург'),
        addressCountry: 'RU'
      },
      areaServed: (C.city || 'Екатеринбург'),
      priceRange: '₽₽',
      currenciesAccepted: 'RUB'
    };
    if (C.phoneHref) data.telephone = C.phoneHref;
    var same = [C.telegram, C.max].filter(Boolean);
    if (same.length) data.sameAs = same;

    var offers = PRODUCTS.filter(function (p) { return p.retail != null; }).map(function (p) {
      return {
        '@type': 'Offer',
        name: p.name,
        price: p.retail,
        priceCurrency: 'RUB',
        availability: p.available === false
          ? 'https://schema.org/OutOfStock'
          : 'https://schema.org/InStock'
      };
    });
    if (offers.length) data.makesOffer = offers;

    tag.textContent = JSON.stringify(data, null, 2);
  }

  /* ------------------------------------------------------------------ */

  document.addEventListener('DOMContentLoaded', function () {
    applyContacts();
    applyDemo();
    renderProducts();
    paintPrices();
    initSwitch();
    initOrder();
    initHeader();
    initReveal();
    applyStructuredData();
  });
})();
