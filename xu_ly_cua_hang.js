/* =====================================================================
 * XỬ LÝ TƯƠNG TÁC CỬA HÀNG — MỘC STUDIO
 * Bao gồm:
 * - Tìm kiếm tiếng Việt không dấu, lọc danh mục & sắp xếp sản phẩm
 * - Xem nhanh sản phẩm, giỏ hàng trượt, mã giảm giá & hoàn tác khi xóa
 * - Đăng ký / đăng nhập thành viên & đặt hàng (tự chọn API PHP hoặc localStorage)
 * - Chuyển đổi giao diện Sáng / Tối & liên kết chỉ đường Google Maps tab mới
 * ===================================================================== */
(function (root) {
  'use strict';

  // Chuẩn hóa chuỗi tiếng Việt về không dấu chữ thường để tìm kiếm chính xác
  function normalizeVN(str) {
    return String(str || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd').replace(/Đ/g, 'D').toLowerCase().trim();
  }

  // Định dạng số tiền sang chuẩn Việt Nam (ví dụ: 249000 -> 249.000₫)
  function formatVND(amount) {
    const num = Math.round(Number(amount) || 0);
    return `${num < 0 ? '-' : ''}${String(Math.abs(num)).replace(/\B(?=(\d{3})+(?!\d))/g, '.')}₫`;
  }

  // Thoát ký tự HTML đặc biệt để tránh lỗi chèn mã độc (XSS)
  function escapeHTML(str) {
    return String(str || '')
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  // Tính phần trăm giảm giá giữa giá gốc và giá bán hiện tại
  function getDiscountPercent(product) {
    if (!product || !product.originalPrice || product.originalPrice <= product.price) return 0;
    return Math.round(((product.originalPrice - product.price) / product.originalPrice) * 100);
  }

  function makeCartKey(productId, variant) {
    return `${productId}__${variant || 'default'}`;
  }

  function normalizeIdentifier(str) {
    const t = String(str || '').trim();
    return !t ? '' : t.includes('@') ? t.toLowerCase() : t.replace(/[\s.-]+/g, '');
  }

  function isValidEmail(str) {
    return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(String(str || '').trim());
  }

  function isValidPhone(str) {
    return /^\d{9,11}$/.test(String(str || '').trim().replace(/[\s.-]+/g, ''));
  }

  // Kiểm tra dữ liệu đăng ký tài khoản (tên, SĐT/email, độ dài mật khẩu)
  function validateRegistration(input) {
    const data = input || {};
    const name = String(data.name || '').trim();
    const normalized = normalizeIdentifier(data.identifier);
    const emailMatch = isValidEmail(normalized);
    const phoneMatch = isValidPhone(normalized);

    if (name.length < 2) return { valid: false, error: 'Vui lòng nhập họ và tên (tối thiểu 2 ký tự).' };
    if (!emailMatch && !phoneMatch) return { valid: false, error: 'Vui lòng nhập số điện thoại (9–11 chữ số) hoặc email hợp lệ.' };
    if (String(data.password || '').length < 6) return { valid: false, error: 'Mật khẩu cần có tối thiểu 6 ký tự.' };
    return {
      valid: true,
      error: '',
      name,
      normalizedIdentifier: normalized,
      email: emailMatch ? normalized : '',
      phone: phoneMatch ? normalized : '',
    };
  }

  function getProductFromMap(map, id) {
    if (!map) return null;
    return typeof map.get === 'function' ? map.get(id) || null : map[id] || null;
  }

  function getTodayISO() {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  }

  // Tính tổng số lượng, tạm tính, tiền giảm voucher, phí ship và tiến trình Freeship
  function calculateCartTotals(cart, productsMap, config, voucherCode, options) {
    const safeCart = Array.isArray(cart) ? cart : [];
    const cfg = config || {};
    const freeshipThreshold = Number(cfg.freeshipThreshold ?? 500000);
    const defaultShippingFee = Number(cfg.defaultShippingFee ?? 30000);
    const vouchers = cfg.vouchers || {};
    const isMember = typeof options === 'boolean' ? options : Boolean(options && options.isMember);
    const today = options && typeof options === 'object' && options.today ? String(options.today) : getTodayISO();

    let totalCartQty = 0, totalRows = 0, selectedQty = 0, selectedRowsCount = 0, subtotal = 0;
    for (const item of safeCart) {
      if (!item) continue;
      const product = getProductFromMap(productsMap, item.productId);
      const qty = Math.floor(Number(item.qty) || 0);
      if (!product || qty <= 0) continue;
      totalRows += 1;
      totalCartQty += qty;
      if (item.selected !== false) {
        selectedRowsCount += 1;
        selectedQty += qty;
        subtotal += Number(product.price) * qty;
      }
    }

    const rawCode = String(voucherCode || '').trim().toUpperCase();
    const voucher = rawCode ? vouchers[rawCode] || null : null;
    let appliedVoucher = null, discount = 0, voucherValid = false, voucherWarning = '';

    if (rawCode) {
      if (!voucher) voucherWarning = `Mã "${rawCode}" không tồn tại hoặc đã hết hạn.`;
      else if (voucher.startsAt && today < String(voucher.startsAt)) voucherWarning = `Mã ${voucher.code} chưa bắt đầu (hiệu lực từ ${voucher.startsAt}).`;
      else if (voucher.endsAt && today > String(voucher.endsAt)) voucherWarning = `Mã ${voucher.code} đã hết hạn áp dụng.`;
      else if (voucher.memberOnly && !isMember) voucherWarning = `Mã ${voucher.code} chỉ áp dụng cho thành viên đã đăng nhập.`;
      else if (selectedQty === 0) voucherWarning = 'Hãy chọn ít nhất 1 sản phẩm trong giỏ để áp dụng mã.';
      else if (subtotal < Number(voucher.minSubtotal || 0)) {
        voucherWarning = `Mã ${voucher.code} áp dụng cho đơn từ ${formatVND(voucher.minSubtotal)} (cần thêm ${formatVND(Number(voucher.minSubtotal) - subtotal)}).`;
      } else {
        voucherValid = true;
        appliedVoucher = voucher;
        if (voucher.type === 'percent') {
          discount = Math.round((subtotal * Number(voucher.value || 0)) / 100);
          if (voucher.maxDiscount) discount = Math.min(discount, Number(voucher.maxDiscount));
        } else if (voucher.type === 'fixed') {
          discount = Number(voucher.value || 0);
        }
        discount = Math.min(subtotal, Math.max(0, discount));
      }
    }

    const hasFreeshipVoucher = Boolean(appliedVoucher && appliedVoucher.type === 'freeship');
    const shippingFee = selectedQty > 0 && subtotal < freeshipThreshold && !hasFreeshipVoucher ? defaultShippingFee : 0;
    const finalTotal = Math.max(0, subtotal - discount) + shippingFee;
    const freeshipRemaining = Math.max(0, freeshipThreshold - subtotal);
    const freeshipUnlocked = selectedQty > 0 && (freeshipRemaining === 0 || hasFreeshipVoucher);
    const freeshipProgress = selectedQty === 0 ? 0 : freeshipUnlocked ? 100 : freeshipThreshold > 0 ? Math.min(100, Math.round((subtotal / freeshipThreshold) * 100)) : 0;

    return {
      totalCartQty, totalRows, selectedQty, selectedRowsCount, subtotal, discount,
      shippingFee, finalTotal, freeshipRemaining, freeshipProgress, freeshipUnlocked,
      appliedVoucher, voucherValid, voucherWarning,
    };
  }

  // Lọc theo danh mục/từ khóa và sắp xếp danh sách sản phẩm
  function filterAndSortProducts(products, options) {
    const list = Array.isArray(products) ? products : [];
    const opts = options || {};
    const query = normalizeVN(opts.search || '');
    const category = opts.category || 'Tất cả';
    const sortBy = opts.sortBy || 'featured';

    const filtered = list.filter((p) => {
      if (category !== 'Tất cả' && p.category !== category) return false;
      return !query || (p._searchKey || normalizeVN(`${p.name} ${p.category} ${p.tag || ''}`)).includes(query);
    });

    if (sortBy === 'price-asc') return [...filtered].sort((a, b) => a.price - b.price);
    if (sortBy === 'price-desc') return [...filtered].sort((a, b) => b.price - a.price);
    if (sortBy === 'discount') {
      return [...filtered].sort((a, b) => getDiscountPercent(b) - getDiscountPercent(a) || b.sold - a.sold);
    }
    return filtered;
  }

  // Tạo ảnh SVG dự phòng nếu ảnh sản phẩm bị lỗi đường dẫn
  function createFallbackSvgUri(label) {
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="400" height="400" viewBox="0 0 400 400"><rect width="400" height="400" fill="#f5f4f0"/><rect x="135" y="135" width="130" height="130" rx="20" fill="#e7e5e0"/><text x="200" y="208" font-family="sans-serif" font-size="22" font-weight="700" fill="#6b7280" text-anchor="middle">${escapeHTML(String(label || 'MỘC').slice(0, 18))}</text></svg>`;
    return `data:image/svg+xml;charset=UTF-8,${encodeURIComponent(svg)}`;
  }

  // Tạo đường dẫn chỉ đường Google Maps (tự lấy vị trí hiện tại làm điểm xuất phát)
  function buildGoogleMapsDirectionsUrl(storeLocation) {
    const loc = storeLocation || {};
    const dest = (typeof loc.lat === 'number' && typeof loc.lng === 'number')
      ? `${loc.lat},${loc.lng}`
      : String(loc.address || 'Số 18 Lê Lợi, Quận 1, TP.HCM');
    return `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(dest)}&travelmode=driving`;
  }

  if (typeof module !== 'undefined' && module.exports) {
    module.exports = {
      normalizeVN, formatVND, escapeHTML, getDiscountPercent, makeCartKey,
      normalizeIdentifier, isValidEmail, isValidPhone, validateRegistration,
      calculateCartTotals, filterAndSortProducts, buildGoogleMapsDirectionsUrl,
    };
  }
  if (typeof document === 'undefined') return;

  document.addEventListener('DOMContentLoaded', () => {
    const $ = (id) => document.getElementById(id);
    const baseCfg = root.SHOP_CONFIG || {};
    const config = { ...baseCfg, vouchers: { ...(baseCfg.vouchers || {}) } };
    const indexProducts = (list) => list.map((p) => ({ ...p, _searchKey: normalizeVN(`${p.name} ${p.category} ${p.tag || ''}`) }));
    let products = indexProducts(Array.isArray(root.SHOP_PRODUCTS) ? root.SHOP_PRODUCTS : []);
    const productsMap = new Map(products.map((p) => [p.id, p]));

    const state = {
      backendMode: 'local', phpUser: null, search: '', category: 'Tất cả', sortBy: 'featured',
      cart: [], voucherCode: '', voucherFeedback: null,
      quickViewProductId: null, quickViewVariant: '', quickViewQty: 1,
      users: [], currentUserId: null, orders: [],
      authTab: 'login', returnToCheckout: false,
    };

    const ls = {
      get(key, fallback) {
        try {
          const raw = localStorage.getItem(key);
          return raw ? JSON.parse(raw) : fallback;
        } catch (_e) { return fallback; }
      },
      set(key, val) {
        try {
          if (val === null) localStorage.removeItem(key);
          else localStorage.setItem(key, JSON.stringify(val));
        } catch (_e) {}
      },
    };

    const cartKey = () => config.storageKey || 'moc_studio_cart_v1';
    const usersKey = () => config.usersStorageKey || 'moc_studio_users_v1';
    const sessionKey = () => config.sessionStorageKey || 'moc_studio_session_v1';
    const ordersKey = () => config.ordersStorageKey || 'moc_studio_orders_v1';

    // --- Khởi tạo chế độ Sáng / Tối (lưu vào localStorage để nhớ lựa chọn) ---
    const themeKey = () => config.themeStorageKey || 'moc_studio_theme_v1';
    function applyTheme(theme, persist) {
      const nextTheme = theme === 'dark' ? 'dark' : 'light';
      document.documentElement.setAttribute('data-theme', nextTheme);
      const toggleBtn = $('theme-toggle-btn');
      const toggleLabel = $('theme-toggle-label');
      if (toggleBtn) {
        toggleBtn.setAttribute('aria-pressed', nextTheme === 'dark' ? 'true' : 'false');
        toggleBtn.title = nextTheme === 'dark' ? 'Chuyển sang chế độ sáng' : 'Chuyển sang chế độ tối';
      }
      if (toggleLabel) toggleLabel.textContent = nextTheme === 'dark' ? 'Sáng' : 'Tối';
      if (persist) {
        try { localStorage.setItem(themeKey(), nextTheme); } catch (_e) {}
      }
    }

    function initThemeAndDirections() {
      // 1. Đọc chế độ Sáng/Tối đã lưu (hoặc mặc định theo cài đặt hệ thống)
      let initialTheme = document.documentElement.getAttribute('data-theme') || 'light';
      try {
        const stored = localStorage.getItem(themeKey());
        if (stored === 'dark' || stored === 'light') initialTheme = stored;
      } catch (_e) {}
      applyTheme(initialTheme, false);

      const toggleBtn = $('theme-toggle-btn');
      if (toggleBtn) {
        toggleBtn.addEventListener('click', () => {
          const current = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
          applyTheme(current === 'dark' ? 'light' : 'dark', true);
        });
      }

      // 2. Đồng bộ địa chỉ và đường dẫn dẫn đường Google Maps (mở tab mới)
      const loc = config.storeLocation || {
        name: 'MỘC STUDIO — Cửa hàng chính',
        address: 'Số 18 Lê Lợi, Quận 1, TP.HCM',
        lat: 10.7745,
        lng: 106.7009,
      };
      const mapsUrl = buildGoogleMapsDirectionsUrl(loc);
      const headerMapBtn = $('header-directions-btn');
      const footerMapLink = $('footer-directions-link');
      const addressText = $('store-address-text');
      if (headerMapBtn) {
        headerMapBtn.href = mapsUrl;
        headerMapBtn.title = `Chỉ đường tới ${loc.address} trên Google Maps`;
      }
      if (footerMapLink) footerMapLink.href = mapsUrl;
      if (addressText) addressText.textContent = loc.address;
    }

    initThemeAndDirections();


    function attachImageFallback(img, label) {
      if (!img || img.dataset.fallbackBound) return;
      img.dataset.fallbackBound = '1';
      img.addEventListener('error', () => {
        if (!img.dataset.fallbackApplied) {
          img.dataset.fallbackApplied = '1';
          img.src = createFallbackSvgUri(label);
        }
      });
    }

    function saveCart() {
      ls.set(cartKey(), { cart: state.cart, voucherCode: state.voucherCode });
    }

    function loadInitialState() {
      const saved = ls.get(cartKey(), {});
      if (Array.isArray(saved.cart)) {
        const deduped = new Map();
        saved.cart.forEach((entry) => {
          const product = entry && productsMap.get(entry.productId);
          if (!product) return;
          const variant = product.variants.includes(entry.variant) ? entry.variant : product.variants[0];
          const qty = Math.max(1, Math.floor(Number(entry.qty) || 1));
          const key = makeCartKey(product.id, variant);
          const prev = deduped.get(key);
          if (prev) { prev.qty += qty; prev.selected = prev.selected || entry.selected !== false; }
          else deduped.set(key, { key, productId: product.id, variant, qty, selected: entry.selected !== false });
        });
        state.cart = Array.from(deduped.values());
      }
      if (typeof saved.voucherCode === 'string') {
        const code = saved.voucherCode.trim().toUpperCase();
        if (config.vouchers[code]) state.voucherCode = code;
      }

      const rawUsers = ls.get(usersKey(), []);
      if (Array.isArray(rawUsers)) state.users = rawUsers.filter((u) => u && u.id && u.identifier);
      const rawOrders = ls.get(ordersKey(), []);
      if (Array.isArray(rawOrders)) state.orders = rawOrders.filter((o) => o && o.id);
      const sess = ls.get(sessionKey(), null);
      if (sess && sess.userId && state.users.some((u) => u.id === sess.userId)) state.currentUserId = sess.userId;
    }

    const getCurrentUser = () =>
      state.backendMode === 'php' ? state.phpUser || null : state.users.find((u) => u.id === state.currentUserId) || null;

    async function apiPost(url, payload) {
      const res = await fetch(url, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(payload || {}),
      });
      if (!(res.headers.get('content-type') || '').includes('application/json')) throw new Error('Máy chủ không phản hồi JSON.');
      const data = await res.json();
      if (!res.ok || !data.ok) throw new Error(data.message || 'Có lỗi xảy ra, vui lòng thử lại.');
      return data;
    }

    function syncBodyScrollLock() {
      const open = $('cart-drawer').classList.contains('is-open') || !$('quick-view-modal').hidden || !$('checkout-modal').hidden || !$('auth-modal').hidden;
      document.body.style.overflow = open ? 'hidden' : '';
    }

    function setModalOpen(el, open) {
      el.hidden = !open;
      syncBodyScrollLock();
    }

    function setTabs(btnA, btnB, panelA, panelB, firstActive) {
      btnA.classList.toggle('is-active', firstActive);
      btnA.setAttribute('aria-selected', String(firstActive));
      btnB.classList.toggle('is-active', !firstActive);
      btnB.setAttribute('aria-selected', String(!firstActive));
      panelA.hidden = !firstActive;
      panelB.hidden = firstActive;
    }

    function fillSummary(prefix, totals) {
      $(`${prefix}-qty`).textContent = `${totals.selectedQty} sản phẩm`;
      $(`${prefix}-subtotal`).textContent = formatVND(totals.subtotal);
      $(`${prefix}-discount-row`).hidden = totals.discount <= 0;
      if (totals.discount > 0) $(`${prefix}-discount`).textContent = `-${formatVND(totals.discount)}`;
      $(`${prefix}-shipping`).textContent = totals.selectedQty === 0 ? formatVND(0) : totals.shippingFee === 0 ? 'Miễn phí' : formatVND(totals.shippingFee);
      $(`${prefix}-total`).textContent = formatVND(totals.finalTotal);
    }

    function showToast(message, opts = {}) {
      const container = $('toast-container');
      const toast = document.createElement('div');
      toast.className = 'toast';
      toast.appendChild(Object.assign(document.createElement('span'), { textContent: message }));

      let timer;
      const dismiss = () => { clearTimeout(timer); toast.remove(); };
      if (opts.actionLabel && typeof opts.onAction === 'function') {
        const btn = Object.assign(document.createElement('button'), { type: 'button', className: 'toast-action', textContent: opts.actionLabel });
        btn.addEventListener('click', () => { opts.onAction(); dismiss(); });
        toast.appendChild(btn);
      }
      while (container.children.length >= 3) container.firstElementChild.remove();
      container.appendChild(toast);
      timer = setTimeout(dismiss, opts.duration || 3600);
    }

    function renderCategoryFilters() {
      const categories = ['Tất cả', ...new Set(products.map((p) => p.category).filter(Boolean))];
      if (!categories.includes(state.category)) state.category = 'Tất cả';
      $('category-filters').innerHTML = categories.map((cat) => {
        const active = state.category === cat;
        return `<button type="button" class="filter-chip${active ? ' is-active' : ''}" data-category="${escapeHTML(cat)}" role="tab" aria-selected="${active}">${escapeHTML(cat)}</button>`;
      }).join('');
    }

    function renderVoucherChips() {
      $('voucher-chips').innerHTML = Object.values(config.vouchers || {}).map((v) => {
        const rule = v.type === 'percent' ? ` (-${v.value}%)` : v.type === 'fixed' ? ` (-${Math.round(v.value / 1000)}k)` : '';
        const season = v.season && v.season !== 'Quanh năm' ? `<span class="voucher-chip-season">${escapeHTML(v.season)}</span>` : '';
        return `<button type="button" class="voucher-chip${v.memberOnly ? ' voucher-chip-member' : ''}" data-voucher="${escapeHTML(v.code)}" title="${escapeHTML(v.label || v.code)}">${escapeHTML(v.code)}${escapeHTML(rule)}${season}</button>`;
      }).join('');
    }

    function renderProducts() {
      const filtered = filterAndSortProducts(products, { search: state.search, category: state.category, sortBy: state.sortBy });
      $('results-count').textContent = `Hiển thị ${filtered.length} sản phẩm`;
      const grid = $('product-grid');
      grid.innerHTML = '';
      $('empty-state').hidden = filtered.length > 0;
      if (!filtered.length) return;

      const frag = document.createDocumentFragment();
      filtered.forEach((p) => {
        const pct = getDiscountPercent(p);
        const card = document.createElement('article');
        card.className = 'product-card';
        card.innerHTML = `
          <div class="card-media">
            <button type="button" class="card-image-btn" data-action="quick-view" data-id="${escapeHTML(p.id)}" aria-label="Xem nhanh ${escapeHTML(p.name)}">
              <img class="card-image" src="${escapeHTML(p.image)}" alt="${escapeHTML(p.name)}" loading="lazy" decoding="async" width="400" height="400" />
            </button>
            <div class="card-badges">
              ${p.tag ? `<span class="badge badge-tag">${escapeHTML(p.tag)}</span>` : ''}
              ${pct > 0 ? `<span class="badge badge-sale">-${pct}%</span>` : ''}
            </div>
          </div>
          <div class="card-body">
            <div class="card-top-meta"><span>${escapeHTML(p.category)}</span><span class="card-rating">★ ${p.rating.toFixed(1)} (${p.sold})</span></div>
            <button type="button" class="card-title-btn" data-action="quick-view" data-id="${escapeHTML(p.id)}">${escapeHTML(p.name)}</button>
            <div class="card-variant-hint">${escapeHTML(p.variantLabel)}: ${escapeHTML(p.variants.join(', '))}</div>
            <div class="card-footer">
              <div class="price-row">
                <span class="price-current">${formatVND(p.price)}</span>
                ${p.originalPrice ? `<span class="price-original">${formatVND(p.originalPrice)}</span>` : ''}
              </div>
              <button type="button" class="btn btn-add-card" data-action="quick-add" data-id="${escapeHTML(p.id)}">+ Thêm vào giỏ</button>
            </div>
          </div>`;
        attachImageFallback(card.querySelector('.card-image'), p.category);
        frag.appendChild(card);
      });
      grid.appendChild(frag);
    }

    function renderCart() {
      const totals = calculateCartTotals(state.cart, productsMap, config, state.voucherCode, { isMember: Boolean(getCurrentUser()) });
      $('cart-badge').textContent = String(totals.totalCartQty);
      $('header-cart-total').textContent = formatVND(totals.finalTotal);
      $('cart-drawer-count').textContent = `${totals.totalCartQty} sản phẩm`;

      const hasItems = totals.totalRows > 0;
      $('cart-clear-btn').hidden = !hasItems;
      $('cart-select-bar').hidden = !hasItems;
      $('cart-empty').hidden = hasItems;
      $('cart-footer').hidden = !hasItems;

      const banner = $('freeship-banner'), fill = $('freeship-bar-fill'), track = $('freeship-track'), fText = $('freeship-text');
      banner.classList.toggle('is-unlocked', totals.freeshipUnlocked);
      fill.style.width = `${totals.freeshipProgress}%`;
      track.setAttribute('aria-valuenow', String(totals.freeshipProgress));
      if (!hasItems) fText.textContent = `Mua thêm ${formatVND(config.freeshipThreshold)} để được miễn phí vận chuyển`;
      else if (totals.selectedQty === 0) fText.textContent = 'Chọn sản phẩm bên dưới để tính ưu đãi Freeship';
      else if (totals.freeshipUnlocked) fText.textContent = 'Đơn hàng của bạn đã được Miễn phí vận chuyển!';
      else fText.innerHTML = `Mua thêm <strong>${formatVND(totals.freeshipRemaining)}</strong> để được miễn phí vận chuyển`;

      const selectAll = $('cart-select-all');
      selectAll.checked = hasItems && totals.selectedRowsCount === totals.totalRows;
      selectAll.indeterminate = hasItems && totals.selectedRowsCount > 0 && totals.selectedRowsCount < totals.totalRows;
      $('cart-select-all-label').textContent = `Chọn tất cả (${totals.selectedRowsCount}/${totals.totalRows})`;

      const listEl = $('cart-items');
      listEl.innerHTML = '';
      if (hasItems) {
        const frag = document.createDocumentFragment();
        state.cart.forEach((item) => {
          const p = productsMap.get(item.productId);
          if (!p) return;
          const row = document.createElement('div');
          row.className = 'cart-item';
          row.innerHTML = `
            <div class="cart-item-check-wrap">
              <input type="checkbox" class="cart-item-checkbox" data-action="toggle-item" data-key="${escapeHTML(item.key)}" aria-label="Chọn ${escapeHTML(p.name)}" ${item.selected !== false ? 'checked' : ''} />
            </div>
            <img class="cart-item-img" src="${escapeHTML(p.image)}" alt="${escapeHTML(p.name)}" loading="lazy" decoding="async" width="72" height="72" />
            <div class="cart-item-info">
              <div class="cart-item-head">
                <h3 class="cart-item-title">${escapeHTML(p.name)}</h3>
                <button type="button" class="cart-item-remove" data-action="remove-item" data-key="${escapeHTML(item.key)}" aria-label="Xóa ${escapeHTML(p.name)}">Xóa</button>
              </div>
              <p class="cart-item-variant">${escapeHTML(p.variantLabel)}: ${escapeHTML(item.variant)}</p>
              <div class="cart-item-bottom">
                <div class="qty-stepper cart-item-stepper">
                  <button type="button" class="qty-btn" data-action="dec-qty" data-key="${escapeHTML(item.key)}" aria-label="Giảm số lượng ${escapeHTML(p.name)}">−</button>
                  <span class="qty-value">${item.qty}</span>
                  <button type="button" class="qty-btn" data-action="inc-qty" data-key="${escapeHTML(item.key)}" aria-label="Tăng số lượng ${escapeHTML(p.name)}">+</button>
                </div>
                <div class="cart-item-price-group">
                  <span class="cart-item-line-total">${formatVND(p.price * item.qty)}</span>
                  <span class="cart-item-unit">${formatVND(p.price)}/sp</span>
                </div>
              </div>
            </div>`;
          attachImageFallback(row.querySelector('.cart-item-img'), p.category);
          frag.appendChild(row);
        });
        listEl.appendChild(frag);
      }

      $('active-voucher-pill').hidden = !state.voucherCode;
      if (state.voucherCode) {
        const vInfo = config.vouchers[state.voucherCode];
        $('active-voucher-code').textContent = vInfo ? `${vInfo.code} (${vInfo.label})` : state.voucherCode;
      }

      const vMsg = $('voucher-message');
      const feedback = state.voucherFeedback || (state.voucherCode && totals.voucherWarning ? { type: 'error', text: totals.voucherWarning } : null);
      vMsg.hidden = !feedback;
      if (feedback) {
        vMsg.textContent = feedback.text;
        vMsg.className = `voucher-message ${feedback.type === 'error' ? 'is-error' : 'is-success'}`;
      }

      fillSummary('summary', totals);
      $('checkout-open-btn').disabled = totals.selectedQty === 0;
    }

    function renderOrderHistory(user) {
      const userOrders = !user ? [] : state.backendMode === 'php' ? state.orders : state.orders.filter((o) => o.userId === user.id);
      $('acc-orders-count').textContent = String(userOrders.length);
      const list = $('account-orders-list');
      list.innerHTML = '';
      $('account-orders-empty').hidden = userOrders.length > 0;
      if (!userOrders.length) return;

      list.innerHTML = userOrders.map((o) => {
        const items = Array.isArray(o.items) ? o.items.map((it) => `${escapeHTML(it.name)} (${escapeHTML(it.variant)}) ×${it.qty}`).join(', ') : '';
        const dateStr = o.createdAt ? new Date(o.createdAt).toLocaleString('vi-VN', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '';
        return `
          <div class="order-history-card">
            <div class="order-history-top"><span class="order-history-code">${escapeHTML(o.id)}</span><span class="order-history-status">Đã đặt</span></div>
            <div class="order-history-meta">${escapeHTML(dateStr)} • ${escapeHTML(o.paymentLabel || 'COD')}</div>
            <p class="order-history-items">${items}</p>
            <div class="order-history-bottom"><span>${Number(o.totalQty || 0)} sản phẩm</span><strong>${formatVND(o.total || 0)}</strong></div>
          </div>`;
      }).join('');
    }

    function renderAuthUI() {
      const user = getCurrentUser();
      $('auth-disclaimer').textContent = state.backendMode === 'php'
        ? 'Tài khoản được bảo mật và lưu trên cơ sở dữ liệu MySQL (PHP).'
        : 'Tài khoản demo được lưu cục bộ trên trình duyệt của bạn.';

      const loggedIn = Boolean(user);
      $('auth-icon').hidden = loggedIn;
      $('auth-avatar').hidden = !loggedIn;
      $('member-banner-guest').hidden = loggedIn;
      $('member-banner-member').hidden = !loggedIn;
      $('checkout-login-hint').hidden = loggedIn;
      $('auth-guest-view').hidden = loggedIn;
      $('auth-account-view').hidden = !loggedIn;

      if (user) {
        const initial = String(user.name || '').trim().charAt(0).toUpperCase() || 'M';
        const parts = String(user.name || '').trim().split(/\s+/).filter(Boolean);
        $('auth-avatar').textContent = initial;
        $('auth-btn-label').textContent = parts.length <= 1 ? (parts[0] || 'Tài khoản') : parts.slice(-2).join(' ');
        $('auth-open-btn').setAttribute('aria-label', `Tài khoản của ${user.name}`);
        $('member-banner-name').textContent = user.name;
        $('account-avatar-lg').textContent = initial;
        $('account-display-name').textContent = user.name;
        $('account-identifier-text').textContent = user.email || user.phone || user.identifier || '';
        $('profile-name').value = user.name || '';
        $('profile-phone').value = user.phone || '';
        $('profile-address').value = user.address || '';
      } else {
        $('auth-btn-label').textContent = 'Đăng nhập';
        $('auth-open-btn').setAttribute('aria-label', 'Đăng nhập hoặc đăng ký thành viên');
      }
      renderOrderHistory(user);
    }

    function setCartDrawerOpen(open) {
      $('drawer-backdrop').hidden = !open;
      $('cart-drawer').classList.toggle('is-open', open);
      $('cart-drawer').setAttribute('aria-hidden', String(!open));
      $('cart-open-btn').setAttribute('aria-expanded', String(open));
      syncBodyScrollLock();
    }

    function openAuthModal(preferredTab) {
      const user = getCurrentUser();
      if (user) {
        setTabs($('acc-tab-profile'), $('acc-tab-orders'), $('account-profile-panel'), $('account-orders-panel'), preferredTab !== 'orders');
        $('profile-saved-msg').hidden = true;
      } else {
        state.authTab = preferredTab === 'register' ? 'register' : 'login';
        setTabs($('auth-tab-login'), $('auth-tab-register'), $('login-form'), $('register-form'), state.authTab === 'login');
        $('login-error').hidden = true;
        $('register-error').hidden = true;
      }
      renderAuthUI();
      setModalOpen($('auth-modal'), true);
      $('auth-open-btn').setAttribute('aria-expanded', 'true');
      (user ? $('auth-close-btn') : state.authTab === 'register' ? $('reg-name') : $('login-identifier')).focus();
    }

    function closeAuthModal() {
      setModalOpen($('auth-modal'), false);
      $('auth-open-btn').setAttribute('aria-expanded', 'false');
      state.returnToCheckout = false;
    }

    function addToCart(productId, variant, qty) {
      const p = productsMap.get(productId);
      if (!p) return;
      const chosen = p.variants.includes(variant) ? variant : p.variants[0];
      const addQty = Math.max(1, Math.floor(Number(qty) || 1));
      const key = makeCartKey(p.id, chosen);
      const existing = state.cart.find((i) => i.key === key);
      if (existing) { existing.qty += addQty; existing.selected = true; }
      else state.cart.push({ key, productId: p.id, variant: chosen, qty: addQty, selected: true });

      saveCart();
      renderCart();
      showToast(`Đã thêm "${p.name}" (${chosen}) vào giỏ`, { actionLabel: 'Xem giỏ', onAction: () => setCartDrawerOpen(true) });
    }

    function removeCartItemWithUndo(key) {
      const idx = state.cart.findIndex((i) => i.key === key);
      if (idx === -1) return;
      const [removed] = state.cart.splice(idx, 1);
      const prevVoucher = state.voucherCode;
      if (!state.cart.length) { state.voucherCode = ''; state.voucherFeedback = null; }
      saveCart();
      renderCart();

      const p = productsMap.get(removed.productId);
      showToast(`Đã xóa "${p ? p.name : 'sản phẩm'}" khỏi giỏ`, {
        actionLabel: 'Hoàn tác', duration: 4500,
        onAction: () => {
          const ex = state.cart.find((i) => i.key === removed.key);
          if (ex) ex.qty += removed.qty;
          else state.cart.splice(Math.min(idx, state.cart.length), 0, removed);
          if (!state.voucherCode && prevVoucher) state.voucherCode = prevVoucher;
          saveCart();
          renderCart();
        },
      });
    }

    function applyVoucherCode(rawCode) {
      const code = String(rawCode || '').trim().toUpperCase();
      if (!code) {
        state.voucherFeedback = { type: 'error', text: 'Vui lòng nhập mã giảm giá.' };
        return renderCart();
      }
      const voucher = config.vouchers[code];
      if (!voucher) {
        state.voucherFeedback = { type: 'error', text: `Mã "${code}" không hợp lệ. Thử: GIAM10, CHAO50 hoặc FREESHIP.` };
        return renderCart();
      }
      const preview = calculateCartTotals(state.cart, productsMap, config, code, { isMember: Boolean(getCurrentUser()) });
      if (preview.voucherWarning) {
        state.voucherFeedback = { type: 'error', text: preview.voucherWarning };
        renderCart();
        if (voucher.memberOnly && !getCurrentUser()) {
          showToast('Đăng nhập thành viên để dùng mã MEMBER15.', { actionLabel: 'Đăng nhập', onAction: () => openAuthModal('login') });
        }
        return;
      }
      state.voucherCode = code;
      state.voucherFeedback = { type: 'success', text: `Đã áp dụng mã ${voucher.code}: ${voucher.label}.` };
      $('voucher-input').value = '';
      saveCart();
      renderCart();
    }

    function openQuickView(productId) {
      const p = productsMap.get(productId);
      if (!p) return;
      state.quickViewProductId = p.id;
      state.quickViewVariant = p.variants[0];
      state.quickViewQty = 1;

      const img = $('qv-image');
      img.src = p.image;
      img.alt = p.name;
      delete img.dataset.fallbackApplied;
      attachImageFallback(img, p.category);

      $('qv-tag').hidden = !p.tag;
      if (p.tag) $('qv-tag').textContent = p.tag;
      const pct = getDiscountPercent(p);
      $('qv-discount-badge').hidden = pct <= 0;
      if (pct > 0) $('qv-discount-badge').textContent = `-${pct}%`;

      $('qv-category').textContent = p.category;
      $('qv-title').textContent = p.name;
      $('qv-rating').textContent = p.rating.toFixed(1);
      $('qv-sold').textContent = String(p.sold);
      $('qv-price').textContent = formatVND(p.price);
      $('qv-original-price').hidden = !p.originalPrice;
      if (p.originalPrice) $('qv-original-price').textContent = formatVND(p.originalPrice);
      $('qv-description').textContent = p.description;
      $('qv-variant-label').textContent = `${p.variantLabel}: ${state.quickViewVariant}`;
      $('qv-qty-value').textContent = '1';

      const renderVariants = () => {
        $('qv-variants').innerHTML = '';
        p.variants.forEach((v) => {
          const btn = Object.assign(document.createElement('button'), {
            type: 'button', textContent: v, className: `variant-pill${v === state.quickViewVariant ? ' is-selected' : ''}`,
          });
          btn.addEventListener('click', () => {
            state.quickViewVariant = v;
            $('qv-variant-label').textContent = `${p.variantLabel}: ${v}`;
            renderVariants();
          });
          $('qv-variants').appendChild(btn);
        });
      };
      renderVariants();
      setModalOpen($('quick-view-modal'), true);
      $('qv-close-btn').focus();
    }

    function clearCheckoutErrors() {
      [['customer-name', 'error-name'], ['customer-phone', 'error-phone'], ['customer-address', 'error-address']].forEach(([inId, errId]) => {
        $(inId).classList.remove('is-invalid');
        $(errId).hidden = true;
        $(errId).textContent = '';
      });
    }

    function openCheckoutModal() {
      const user = getCurrentUser();
      const totals = calculateCartTotals(state.cart, productsMap, config, state.voucherCode, { isMember: Boolean(user) });
      if (totals.selectedQty === 0) return showToast('Vui lòng chọn ít nhất 1 sản phẩm để đặt hàng.');

      setCartDrawerOpen(false);
      clearCheckoutErrors();
      $('checkout-form-view').hidden = false;
      $('checkout-success').hidden = true;
      $('checkout-login-hint').hidden = Boolean(user);

      if (user) {
        if (!$('customer-name').value.trim() && user.name) $('customer-name').value = user.name;
        if (!$('customer-phone').value.trim() && user.phone) $('customer-phone').value = user.phone;
        if (!$('customer-address').value.trim() && user.address) $('customer-address').value = user.address;
      }

      const listEl = $('checkout-items-list');
      listEl.innerHTML = '';
      state.cart.forEach((item) => {
        if (item.selected === false) return;
        const p = productsMap.get(item.productId);
        if (!p) return;
        const row = document.createElement('div');
        row.className = 'checkout-item-row';
        row.innerHTML = `<img src="${escapeHTML(p.image)}" alt="${escapeHTML(p.name)}" /><div class="checkout-item-meta"><strong>${escapeHTML(p.name)}</strong><span>${escapeHTML(item.variant)} × ${item.qty}</span></div><strong>${formatVND(p.price * item.qty)}</strong>`;
        attachImageFallback(row.querySelector('img'), p.category);
        listEl.appendChild(row);
      });

      fillSummary('checkout', totals);
      setModalOpen($('checkout-modal'), true);
      $('customer-name').focus();
    }

    function handleApplyMemberVoucherAction() {
      if (state.cart.length > 0) { applyVoucherCode('MEMBER15'); setCartDrawerOpen(true); }
      else showToast('Hãy thêm sản phẩm vào giỏ rồi chọn mã MEMBER15 nhé!');
    }

    // Event bindings (debounced search for low-end CPUs)
    let searchTimer = null;
    $('search-input').addEventListener('input', (e) => {
      state.search = e.target.value;
      $('search-clear').hidden = state.search.length === 0;
      clearTimeout(searchTimer);
      searchTimer = setTimeout(renderProducts, 120);
    });
    $('search-clear').addEventListener('click', () => {
      state.search = '';
      $('search-input').value = '';
      $('search-clear').hidden = true;
      renderProducts();
      $('search-input').focus();
    });
    $('category-filters').addEventListener('click', (e) => {
      const btn = e.target.closest('.filter-chip');
      if (!btn) return;
      state.category = btn.dataset.category || 'Tất cả';
      renderCategoryFilters();
      renderProducts();
    });
    $('sort-select').addEventListener('change', (e) => { state.sortBy = e.target.value; renderProducts(); });
    $('reset-filters-btn').addEventListener('click', () => {
      state.search = ''; state.category = 'Tất cả'; state.sortBy = 'featured';
      $('search-input').value = ''; $('search-clear').hidden = true; $('sort-select').value = 'featured';
      renderCategoryFilters(); renderProducts();
    });

    $('product-grid').addEventListener('click', (e) => {
      const target = e.target.closest('[data-action]');
      if (!target) return;
      const { action, id } = target.dataset;
      if (action === 'quick-view') openQuickView(id);
      else if (action === 'quick-add') {
        const p = productsMap.get(id);
        if (!p) return;
        addToCart(id, p.variants[0], 1);
        target.classList.add('is-added');
        target.textContent = '✓ Đã thêm';
        clearTimeout(target._addedTimer);
        target._addedTimer = setTimeout(() => { target.classList.remove('is-added'); target.textContent = '+ Thêm vào giỏ'; }, 900);
      }
    });

    $('qv-close-btn').addEventListener('click', () => { setModalOpen($('quick-view-modal'), false); state.quickViewProductId = null; });
    $('quick-view-modal').addEventListener('click', (e) => { if (e.target === $('quick-view-modal')) { setModalOpen($('quick-view-modal'), false); state.quickViewProductId = null; } });
    $('qv-qty-dec').addEventListener('click', () => { state.quickViewQty = Math.max(1, state.quickViewQty - 1); $('qv-qty-value').textContent = String(state.quickViewQty); });
    $('qv-qty-inc').addEventListener('click', () => { state.quickViewQty = Math.min(99, state.quickViewQty + 1); $('qv-qty-value').textContent = String(state.quickViewQty); });
    $('qv-add-btn').addEventListener('click', () => {
      if (state.quickViewProductId) {
        addToCart(state.quickViewProductId, state.quickViewVariant, state.quickViewQty);
        setModalOpen($('quick-view-modal'), false);
        state.quickViewProductId = null;
      }
    });

    $('cart-open-btn').addEventListener('click', () => setCartDrawerOpen(true));
    [$('cart-close-btn'), $('drawer-backdrop'), $('cart-empty-shop-btn')].forEach((el) => el.addEventListener('click', () => setCartDrawerOpen(false)));

    $('cart-select-all').addEventListener('change', (e) => {
      state.cart.forEach((i) => { i.selected = e.target.checked; });
      saveCart(); renderCart();
    });
    $('cart-clear-btn').addEventListener('click', () => {
      if (!state.cart.length) return;
      const snapCart = state.cart.map((i) => ({ ...i })), snapVoucher = state.voucherCode;
      state.cart = []; state.voucherCode = ''; state.voucherFeedback = null;
      saveCart(); renderCart();
      showToast('Đã xóa toàn bộ giỏ hàng', {
        actionLabel: 'Hoàn tác', duration: 4500,
        onAction: () => { state.cart = snapCart; state.voucherCode = snapVoucher; saveCart(); renderCart(); },
      });
    });

    $('cart-items').addEventListener('click', (e) => {
      const btn = e.target.closest('button[data-action]');
      if (!btn) return;
      const { action, key } = btn.dataset;
      if (action === 'remove-item') return removeCartItemWithUndo(key);
      const item = state.cart.find((entry) => entry.key === key);
      if (!item) return;
      const next = item.qty + (action === 'inc-qty' ? 1 : -1);
      if (next <= 0) removeCartItemWithUndo(key);
      else { item.qty = next; saveCart(); renderCart(); }
    });

    $('cart-items').addEventListener('change', (e) => {
      const cb = e.target.closest('input[data-action="toggle-item"]');
      const item = cb && state.cart.find((i) => i.key === cb.dataset.key);
      if (item) { item.selected = cb.checked; saveCart(); renderCart(); }
    });

    $('voucher-form').addEventListener('submit', (e) => { e.preventDefault(); applyVoucherCode($('voucher-input').value); });
    $('voucher-chips').addEventListener('click', (e) => {
      const chip = e.target.closest('.voucher-chip');
      if (chip && chip.dataset.voucher) { $('voucher-input').value = chip.dataset.voucher; applyVoucherCode(chip.dataset.voucher); }
    });
    $('voucher-remove-btn').addEventListener('click', () => { state.voucherCode = ''; state.voucherFeedback = null; saveCart(); renderCart(); });

    $('checkout-open-btn').addEventListener('click', openCheckoutModal);
    [$('checkout-close-btn'), $('order-continue-btn')].forEach((el) => el.addEventListener('click', () => setModalOpen($('checkout-modal'), false)));
    $('checkout-modal').addEventListener('click', (e) => { if (e.target === $('checkout-modal')) setModalOpen($('checkout-modal'), false); });
    $('checkout-form').addEventListener('change', (e) => { if (e.target.name === 'paymentMethod') $('bank-transfer-note').hidden = e.target.value !== 'bank'; });

    $('checkout-form').addEventListener('submit', async (e) => {
      e.preventDefault();
      clearCheckoutErrors();
      const name = $('customer-name').value.trim();
      const phone = $('customer-phone').value.trim().replace(/[\s.-]/g, '');
      const address = $('customer-address').value.trim();
      const note = $('customer-note').value.trim();

      let valid = true;
      const fail = (inId, errId, msg) => { $(inId).classList.add('is-invalid'); $(errId).textContent = msg; $(errId).hidden = false; valid = false; };
      if (name.length < 2) fail('customer-name', 'error-name', 'Vui lòng nhập họ tên người nhận.');
      if (!isValidPhone(phone)) fail('customer-phone', 'error-phone', 'Số điện thoại không hợp lệ (cần 9–11 chữ số).');
      if (address.length < 5) fail('customer-address', 'error-address', 'Vui lòng nhập địa chỉ nhận hàng cụ thể.');
      if (!valid) return;

      const user = getCurrentUser();
      const totals = calculateCartTotals(state.cart, productsMap, config, state.voucherCode, { isMember: Boolean(user) });
      if (totals.selectedQty === 0) {
        setModalOpen($('checkout-modal'), false);
        return showToast('Giỏ hàng không có sản phẩm nào được chọn.');
      }

      const pmInput = $('checkout-form').querySelector('input[name="paymentMethod"]:checked');
      const paymentMethod = pmInput ? pmInput.value : 'cod';
      let paymentLabel = paymentMethod === 'bank' ? 'Chuyển khoản QR' : 'Thanh toán khi nhận hàng (COD)';
      let orderId = `#MC-${Math.floor(100000 + Math.random() * 900000)}`;
      let paidTotal = totals.finalTotal;

      const orderedItems = state.cart.filter((i) => i.selected !== false && productsMap.has(i.productId)).map((i) => {
        const p = productsMap.get(i.productId);
        return { productId: p.id, name: p.name, variant: i.variant, qty: i.qty, price: p.price };
      });

      if (state.backendMode === 'php') {
        const btn = $('checkout-submit-btn');
        btn.disabled = true; btn.textContent = 'Đang xử lý đơn hàng...';
        try {
          const data = await apiPost('api/don_hang.php', {
            customerName: name, customerPhone: phone, customerAddress: address, customerNote: note, paymentMethod,
            voucherCode: totals.appliedVoucher ? totals.appliedVoucher.code : '',
            items: orderedItems.map(({ productId, variant, qty }) => ({ productId, variant, qty })),
          });
          orderId = data.order.id;
          paymentLabel = data.order.paymentLabel || paymentLabel;
          paidTotal = Number(data.order.total ?? paidTotal);
          if (user && Array.isArray(data.orders)) {
            state.orders = data.orders;
            if (!user.phone) user.phone = phone;
            if (!user.address) user.address = address;
            renderAuthUI();
          }
        } catch (err) {
          return showToast(err.message || 'Không thể đặt hàng lúc này.');
        } finally {
          btn.disabled = false; btn.textContent = 'Xác nhận đặt hàng';
        }
      } else if (user) {
        state.orders.unshift({
          id: orderId, userId: user.id, createdAt: new Date().toISOString(), items: orderedItems,
          totalQty: totals.selectedQty, subtotal: totals.subtotal, discount: totals.discount,
          shippingFee: totals.shippingFee, total: totals.finalTotal, paymentLabel,
          customerName: name, customerPhone: phone, customerAddress: address,
          voucherCode: totals.appliedVoucher ? totals.appliedVoucher.code : '',
        });
        ls.set(ordersKey(), state.orders);
        if (!user.phone || !user.address) {
          user.phone = user.phone || phone;
          user.address = user.address || address;
          ls.set(usersKey(), state.users);
        }
        renderAuthUI();
      }

      $('order-code').textContent = orderId;
      $('order-customer-name').textContent = name;
      $('order-customer-phone').textContent = phone;
      $('order-customer-address').textContent = address;
      $('order-payment-label').textContent = paymentLabel;
      $('order-total-paid').textContent = formatVND(paidTotal);

      state.cart = state.cart.filter((i) => i.selected === false);
      if (!state.cart.length) { state.voucherCode = ''; state.voucherFeedback = null; }
      saveCart(); renderCart();

      $('checkout-form').reset();
      $('bank-transfer-note').hidden = true;
      $('checkout-form-view').hidden = true;
      $('checkout-success').hidden = false;
    });

    $('auth-open-btn').addEventListener('click', () => openAuthModal('login'));
    $('auth-close-btn').addEventListener('click', closeAuthModal);
    $('auth-modal').addEventListener('click', (e) => { if (e.target === $('auth-modal')) closeAuthModal(); });
    $('auth-tab-login').addEventListener('click', () => { state.authTab = 'login'; setTabs($('auth-tab-login'), $('auth-tab-register'), $('login-form'), $('register-form'), true); });
    $('auth-tab-register').addEventListener('click', () => { state.authTab = 'register'; setTabs($('auth-tab-login'), $('auth-tab-register'), $('login-form'), $('register-form'), false); });
    $('acc-tab-profile').addEventListener('click', () => { setTabs($('acc-tab-profile'), $('acc-tab-orders'), $('account-profile-panel'), $('account-orders-panel'), true); $('profile-saved-msg').hidden = true; });
    $('acc-tab-orders').addEventListener('click', () => setTabs($('acc-tab-profile'), $('acc-tab-orders'), $('account-profile-panel'), $('account-orders-panel'), false));

    $('banner-register-btn').addEventListener('click', () => openAuthModal('register'));
    $('banner-login-btn').addEventListener('click', () => openAuthModal('login'));
    $('banner-account-btn').addEventListener('click', () => openAuthModal('orders'));
    $('banner-apply-member-voucher').addEventListener('click', handleApplyMemberVoucherAction);
    $('account-apply-voucher-btn').addEventListener('click', () => { closeAuthModal(); handleApplyMemberVoucherAction(); });
    $('checkout-login-btn').addEventListener('click', () => { state.returnToCheckout = true; $('checkout-modal').hidden = true; openAuthModal('login'); });

    $('login-form').addEventListener('submit', async (e) => {
      e.preventDefault();
      $('login-error').hidden = true;
      const identifier = normalizeIdentifier($('login-identifier').value);
      const password = $('login-password').value;
      const showErr = (msg) => { $('login-error').textContent = msg; $('login-error').hidden = false; };
      if (!identifier || !password) return showErr('Vui lòng nhập đầy đủ SĐT/Email và mật khẩu.');

      const resumeCheckout = state.returnToCheckout;
      let loggedUser = null;
      if (state.backendMode === 'php') {
        try {
          const data = await apiPost('api/tai_khoan.php', { action: 'login', identifier, password });
          state.phpUser = data.user;
          state.orders = Array.isArray(data.orders) ? data.orders : [];
          loggedUser = data.user;
        } catch (err) { return showErr(err.message); }
      } else {
        loggedUser = state.users.find((u) => u.identifier === identifier && u.password === password);
        if (!loggedUser) return showErr('Thông tin đăng nhập chưa đúng hoặc tài khoản chưa tồn tại.');
        state.currentUserId = loggedUser.id;
        ls.set(sessionKey(), { userId: loggedUser.id });
      }

      $('login-form').reset();
      renderAuthUI(); renderCart(); closeAuthModal();
      if (resumeCheckout) openCheckoutModal();
      else showToast(`Đăng nhập thành công! Xin chào ${loggedUser.name}.`);
    });

    $('register-form').addEventListener('submit', async (e) => {
      e.preventDefault();
      $('register-error').hidden = true;
      const check = validateRegistration({ name: $('reg-name').value, identifier: $('reg-identifier').value, password: $('reg-password').value });
      const showErr = (msg) => { $('register-error').textContent = msg; $('register-error').hidden = false; };
      if (!check.valid) return showErr(check.error);

      const resumeCheckout = state.returnToCheckout;
      const addressVal = $('reg-address').value.trim();

      if (state.backendMode === 'php') {
        try {
          const data = await apiPost('api/tai_khoan.php', {
            action: 'register', name: check.name, identifier: check.normalizedIdentifier,
            password: $('reg-password').value, address: addressVal,
          });
          state.phpUser = data.user;
          state.orders = Array.isArray(data.orders) ? data.orders : [];
        } catch (err) { return showErr(err.message); }
      } else {
        if (state.users.some((u) => u.identifier === check.normalizedIdentifier)) return showErr('SĐT hoặc Email này đã được đăng ký trước đó.');
        const newUser = {
          id: `usr_${Date.now()}`, name: check.name, identifier: check.normalizedIdentifier,
          phone: check.phone, email: check.email, address: addressVal,
          password: $('reg-password').value, createdAt: new Date().toISOString(),
        };
        state.users.push(newUser);
        state.currentUserId = newUser.id;
        ls.set(usersKey(), state.users);
        ls.set(sessionKey(), { userId: newUser.id });
      }

      $('register-form').reset();
      renderAuthUI(); renderCart(); closeAuthModal();
      if (resumeCheckout) openCheckoutModal();
      else showToast('Đăng ký thành công! Bạn đã nhận mã MEMBER15 (-15%).', { actionLabel: 'Dùng MEMBER15', duration: 4500, onAction: handleApplyMemberVoucherAction });
    });

    $('profile-form').addEventListener('submit', async (e) => {
      e.preventDefault();
      const user = getCurrentUser();
      if (!user) return;
      const name = $('profile-name').value.trim();
      const phone = $('profile-phone').value.trim().replace(/[\s.-]+/g, '');
      const address = $('profile-address').value.trim();
      if (name.length < 2) return showToast('Họ tên cần tối thiểu 2 ký tự.');
      if (phone && !isValidPhone(phone)) return showToast('Số điện thoại mặc định cần có 9–11 chữ số.');

      if (state.backendMode === 'php') {
        try {
          const data = await apiPost('api/tai_khoan.php', { action: 'profile', name, phone, address });
          state.phpUser = data.user;
        } catch (err) { return showToast(err.message); }
      } else {
        user.name = name; user.phone = phone; user.address = address;
        ls.set(usersKey(), state.users);
      }
      renderAuthUI();
      $('profile-saved-msg').hidden = false;
    });

    $('logout-btn').addEventListener('click', async () => {
      if (state.backendMode === 'php') {
        try { await apiPost('api/tai_khoan.php', { action: 'logout' }); } catch (_e) {}
        state.phpUser = null; state.orders = [];
      } else {
        state.currentUserId = null; ls.set(sessionKey(), null);
      }
      if (state.voucherCode && config.vouchers[state.voucherCode] && config.vouchers[state.voucherCode].memberOnly) {
        state.voucherCode = ''; state.voucherFeedback = null; saveCart();
      }
      renderAuthUI(); renderCart(); closeAuthModal();
      showToast('Đã đăng xuất tài khoản.');
    });

    async function initBackend() {
      const ctrl = typeof AbortController !== 'undefined' ? new AbortController() : null;
      const timer = ctrl ? setTimeout(() => ctrl.abort(), 3000) : null;
      try {
        const res = await fetch('api/khoi_tao_du_lieu.php', { credentials: 'same-origin', cache: 'no-store', signal: ctrl ? ctrl.signal : undefined });
        if (!(res.headers.get('content-type') || '').includes('application/json')) return;
        const data = await res.json();
        if (res.status === 503 && data && data.needsSetup) { $('setup-notice').hidden = false; return; }
        if (!res.ok || !data || !data.ok || data.mode !== 'php') return;

        state.backendMode = 'php';
        state.phpUser = data.user || null;
        state.orders = Array.isArray(data.orders) ? data.orders : [];
        if (Array.isArray(data.products)) {
          products = indexProducts(data.products);
          productsMap.clear();
          products.forEach((p) => productsMap.set(p.id, p));
        }
        if (data.config) Object.assign(config, data.config);

        const prevLen = state.cart.length;
        state.cart = state.cart.filter((i) => productsMap.has(i.productId));
        if (state.voucherCode && !config.vouchers[state.voucherCode]) state.voucherCode = '';
        if (state.cart.length !== prevLen || !state.voucherCode) saveCart();

        renderCategoryFilters(); renderVoucherChips(); renderProducts(); renderAuthUI(); renderCart();
      } catch (_e) {} finally {
        if (timer) clearTimeout(timer);
      }
    }

    document.addEventListener('keydown', (e) => {
      if (e.key !== 'Escape') return;
      if (!$('auth-modal').hidden) closeAuthModal();
      else if (!$('checkout-modal').hidden) setModalOpen($('checkout-modal'), false);
      else if (!$('quick-view-modal').hidden) { setModalOpen($('quick-view-modal'), false); state.quickViewProductId = null; }
      else if ($('cart-drawer').classList.contains('is-open')) setCartDrawerOpen(false);
    });

    loadInitialState();
    renderCategoryFilters();
    renderVoucherChips();
    renderProducts();
    renderAuthUI();
    renderCart();
    initBackend();
  });
})(typeof window !== 'undefined' ? window : globalThis);
