/* =====================================================================
 * XỬ LÝ TƯƠNG TÁC CỬA HÀNG — MỘC STUDIO (bản gọn, dễ đọc cho sinh viên)
 * Gồm: tìm kiếm/lọc sản phẩm, xem nhanh, giỏ hàng + voucher + hoàn tác,
 *      đăng ký/đăng nhập + đặt hàng (PHP hoặc localStorage), Sáng/Tối, Google Maps.
 * ===================================================================== */
(function(root) {
        'use strict';

        // ===== 1. CÁC HÀM TIỆN ÍCH DÙNG CHUNG =====
        const normalizeVN = (str) => String(str || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd').replace(/Đ/g, 'D').toLowerCase().trim();
        const formatVND = (amount) => { const n = Math.round(Number(amount) || 0); return `${n < 0 ? '-' : ''}${String(Math.abs(n)).replace(/\B(?=(\d{3})+(?!\d))/g, '.')}₫`; };
        const escapeHTML = (str) => String(str || '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])); // Chống lỗi XSS
        const getDiscountPercent = (p) => (p && p.originalPrice > p.price ? Math.round(((p.originalPrice - p.price) / p.originalPrice) * 100) : 0);
        const makeCartKey = (productId, variant) => `${productId}__${variant || 'default'}`; // Khóa duy nhất theo SP + biến thể
        const normalizeIdentifier = (str) => { const t = String(str || '').trim(); return !t ? '' : t.includes('@') ? t.toLowerCase() : t.replace(/[\s.-]+/g, ''); };
        const isValidEmail = (str) => /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(String(str || '').trim());
        const isValidPhone = (str) => /^\d{9,11}$/.test(String(str || '').trim().replace(/[\s.-]+/g, ''));
        const getProductFromMap = (map, id) => (!map ? null : typeof map.get === 'function' ? map.get(id) || null : map[id] || null);
        const getTodayISO = () => { const d = new Date(); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };

        // Kiểm tra dữ liệu form đăng ký (tên >= 2 ký tự, SĐT/email hợp lệ, mật khẩu >= 6 ký tự)
        function validateRegistration(input = {}) {
            const name = String(input.name || '').trim();
            const normalized = normalizeIdentifier(input.identifier);
            const isEmail = isValidEmail(normalized),
                isPhone = isValidPhone(normalized);
            if (name.length < 2) return { valid: false, error: 'Vui lòng nhập họ và tên (tối thiểu 2 ký tự).' };
            if (!isEmail && !isPhone) return { valid: false, error: 'Vui lòng nhập số điện thoại (9–11 chữ số) hoặc email hợp lệ.' };
            if (String(input.password || '').length < 6) return { valid: false, error: 'Mật khẩu cần có tối thiểu 6 ký tự.' };
            return { valid: true, error: '', name, normalizedIdentifier: normalized, email: isEmail ? normalized : '', phone: isPhone ? normalized : '' };
        }

        // Tính tổng số lượng, tạm tính, giảm giá voucher, phí ship & tiến trình Freeship
        function calculateCartTotals(cart, productsMap, config = {}, voucherCode, options) {
            const freeshipThreshold = Number(config.freeshipThreshold != null ? config.freeshipThreshold : 500000);
            const defaultShippingFee = Number(config.defaultShippingFee != null ? config.defaultShippingFee : 30000);
            const vouchers = config.vouchers || {};
            const isMember = typeof options === 'boolean' ? options : Boolean(options && options.isMember);
            const today = options && typeof options === 'object' && options.today ? String(options.today) : getTodayISO();

            let totalCartQty = 0,
                totalRows = 0,
                selectedQty = 0,
                selectedRowsCount = 0,
                subtotal = 0;
            for (const item of(Array.isArray(cart) ? cart : [])) {
                const product = item && getProductFromMap(productsMap, item.productId);
                const qty = Math.floor(Number(item && item.qty) || 0);
                if (!product || qty <= 0) continue;
                totalRows += 1;
                totalCartQty += qty;
                if (item.selected !== false) {
                    selectedRowsCount += 1;
                    selectedQty += qty;
                    subtotal += Number(product.price) * qty;
                }
            }

            // Kiểm tra và tính tiền giảm theo mã voucher
            const rawCode = String(voucherCode || '').trim().toUpperCase();
            const voucher = rawCode ? vouchers[rawCode] || null : null;
            let appliedVoucher = null,
                discount = 0,
                voucherValid = false,
                voucherWarning = '';
            if (rawCode) {
                if (!voucher) voucherWarning = `Mã "${rawCode}" không tồn tại hoặc đã hết hạn.`;
                else if (voucher.startsAt && today < String(voucher.startsAt)) voucherWarning = `Mã ${voucher.code} chưa bắt đầu (hiệu lực từ ${voucher.startsAt}).`;
                else if (voucher.endsAt && today > String(voucher.endsAt)) voucherWarning = `Mã ${voucher.code} đã hết hạn áp dụng.`;
                else if (voucher.memberOnly && !isMember) voucherWarning = `Mã ${voucher.code} chỉ áp dụng cho thành viên đã đăng nhập.`;
                else if (selectedQty === 0) voucherWarning = 'Hãy chọn ít nhất 1 sản phẩm trong giỏ để áp dụng mã.';
                else if (subtotal < Number(voucher.minSubtotal || 0)) voucherWarning = `Mã ${voucher.code} áp dụng cho đơn từ ${formatVND(voucher.minSubtotal)} (cần thêm ${formatVND(Number(voucher.minSubtotal) - subtotal)}).`;
                else {
                    voucherValid = true;
                    appliedVoucher = voucher;
                    if (voucher.type === 'percent') {
                        discount = Math.round((subtotal * Number(voucher.value || 0)) / 100);
                        if (voucher.maxDiscount) discount = Math.min(discount, Number(voucher.maxDiscount));
                    } else if (voucher.type === 'fixed') discount = Number(voucher.value || 0);
                    discount = Math.min(subtotal, Math.max(0, discount));
                }
            }

            const hasFreeshipVoucher = Boolean(appliedVoucher && appliedVoucher.type === 'freeship');
            const shippingFee = selectedQty > 0 && subtotal < freeshipThreshold && !hasFreeshipVoucher ? defaultShippingFee : 0;
            const freeshipRemaining = Math.max(0, freeshipThreshold - subtotal);
            const freeshipUnlocked = selectedQty > 0 && (freeshipRemaining === 0 || hasFreeshipVoucher);
            const freeshipProgress = selectedQty === 0 ? 0 : freeshipUnlocked ? 100 : freeshipThreshold > 0 ? Math.min(100, Math.round((subtotal / freeshipThreshold) * 100)) : 0;
            return { totalCartQty, totalRows, selectedQty, selectedRowsCount, subtotal, discount, shippingFee, finalTotal: Math.max(0, subtotal - discount) + shippingFee, freeshipRemaining, freeshipProgress, freeshipUnlocked, appliedVoucher, voucherValid, voucherWarning };
        }

        // Lọc sản phẩm theo danh mục / từ khóa không dấu và sắp xếp
        function filterAndSortProducts(products, { search = '', category = 'Tất cả', sortBy = 'featured' } = {}) {
            const query = normalizeVN(search);
            const filtered = (Array.isArray(products) ? products : []).filter((p) => {
                if (category !== 'Tất cả' && p.category !== category) return false;
                return !query || (p._searchKey || normalizeVN(`${p.name} ${p.category} ${p.tag || ''}`)).includes(query);
            });
            if (sortBy === 'price-asc') return [...filtered].sort((a, b) => a.price - b.price);
            if (sortBy === 'price-desc') return [...filtered].sort((a, b) => b.price - a.price);
            if (sortBy === 'discount') return [...filtered].sort((a, b) => getDiscountPercent(b) - getDiscountPercent(a) || b.sold - a.sold);
            return filtered;
        }

        // Ảnh SVG dự phòng khi ảnh sản phẩm bị lỗi & URL chỉ đường Google Maps
        const createFallbackSvgUri = (label) => `data:image/svg+xml;charset=UTF-8,${encodeURIComponent(`<svg xmlns="http://www.w3.org/2000/svg" width="400" height="400" viewBox="0 0 400 400"><rect width="400" height="400" fill="#f5f4f0"/><rect x="135" y="135" width="130" height="130" rx="20" fill="#e7e5e0"/><text x="200" y="208" font-family="sans-serif" font-size="22" font-weight="700" fill="#6b7280" text-anchor="middle">${escapeHTML(String(label || 'MỘC').slice(0, 18))}</text></svg>`)}`;
  const buildGoogleMapsDirectionsUrl = (loc = {}) => {
    const dest = typeof loc.lat === 'number' && typeof loc.lng === 'number' ? `${loc.lat},${loc.lng}` : String(loc.address || 'Số 18 Lê Lợi, Quận 1, TP.HCM');
    return `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(dest)}&travelmode=driving`;
  };

  // Xuất hàm tiện ích khi chạy test bằng Node.js
  if (typeof module !== 'undefined' && module.exports) {
    module.exports = { normalizeVN, formatVND, escapeHTML, getDiscountPercent, makeCartKey, normalizeIdentifier, isValidEmail, isValidPhone, validateRegistration, calculateCartTotals, filterAndSortProducts, buildGoogleMapsDirectionsUrl };
  }
  if (typeof document === 'undefined') return;

  // ===== 2. KHỞI TẠO TRẠNG THÁI, STORAGE & API =====
  document.addEventListener('DOMContentLoaded', () => {
    const $ = (id) => document.getElementById(id); // Rút gọn lấy phần tử theo ID
    const on = (id, ev, fn) => $(id).addEventListener(ev, fn); // Rút gọn gắn sự kiện
    const baseCfg = root.SHOP_CONFIG || {};
    const config = { ...baseCfg, vouchers: { ...(baseCfg.vouchers || {}) } };
    const indexProducts = (list) => list.map((p) => ({ ...p, _searchKey: normalizeVN(`${p.name} ${p.category} ${p.tag || ''}`) }));
    let products = indexProducts(Array.isArray(root.SHOP_PRODUCTS) ? root.SHOP_PRODUCTS : []);
    const productsMap = new Map(products.map((p) => [p.id, p]));

    // Trạng thái toàn bộ cửa hàng
    const state = {
      backendMode: 'local', phpUser: null, search: '', category: 'Tất cả', sortBy: 'featured',
      cart: [], voucherCode: '', voucherFeedback: null, quickViewProductId: null, quickViewVariant: '', quickViewQty: 1,
      users: [], currentUserId: null, orders: [], authTab: 'login', returnToCheckout: false,
    };

    // Helper đọc/ghi localStorage an toàn (bắt lỗi nếu trình duyệt chặn storage)
    const ls = {
      get: (key, fallback) => { try { const raw = localStorage.getItem(key); return raw ? JSON.parse(raw) : fallback; } catch { return fallback; } },
      set: (key, val) => { try { if (val === null) localStorage.removeItem(key); else localStorage.setItem(key, JSON.stringify(val)); } catch {} },
    };
    const cartKey = () => config.storageKey || 'moc_studio_cart_v1';
    const usersKey = () => config.usersStorageKey || 'moc_studio_users_v1';
    const sessionKey = () => config.sessionStorageKey || 'moc_studio_session_v1';
    const ordersKey = () => config.ordersStorageKey || 'moc_studio_orders_v1';
    const themeKey = () => config.themeStorageKey || 'moc_studio_theme_v1';
    const getCurrentUser = () => (state.backendMode === 'php' ? state.phpUser || null : state.users.find((u) => u.id === state.currentUserId) || null);
    const saveCart = () => ls.set(cartKey(), { cart: state.cart, voucherCode: state.voucherCode });

    // Gửi POST JSON lên backend PHP
    async function apiPost(url, payload) {
      const res = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(payload || {}) });
      if (!(res.headers.get('content-type') || '').includes('application/json')) throw new Error('Máy chủ không phản hồi JSON.');
      const data = await res.json();
      if (!res.ok || !data.ok) throw new Error(data.message || 'Có lỗi xảy ra, vui lòng thử lại.');
      return data;
    }

    // ===== 3. CHẾ ĐỘ SÁNG/TỐI & CHỈ ĐƯỜNG GOOGLE MAPS =====
    function applyTheme(theme, persist) {
      const next = theme === 'dark' ? 'dark' : 'light';
      document.documentElement.setAttribute('data-theme', next);
      const btn = $('theme-toggle-btn'), label = $('theme-toggle-label');
      if (btn) { btn.setAttribute('aria-pressed', String(next === 'dark')); btn.title = next === 'dark' ? 'Chuyển sang chế độ sáng' : 'Chuyển sang chế độ tối'; }
      if (label) label.textContent = next === 'dark' ? 'Sáng' : 'Tối';
      if (persist) try { localStorage.setItem(themeKey(), next); } catch {}
    }
    function initThemeAndDirections() {
      let initial = document.documentElement.getAttribute('data-theme') || 'light';
      try { const s = localStorage.getItem(themeKey()); if (s === 'dark' || s === 'light') initial = s; } catch {}
      applyTheme(initial, false);
      $('theme-toggle-btn')?.addEventListener('click', () => applyTheme(document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark', true));

      const loc = config.storeLocation || { name: 'MỘC STUDIO — Cửa hàng chính', address: '153 trần đại nghĩa,hà nội', lat: 21.028511, lng: 105.804817 };
      const mapsUrl = buildGoogleMapsDirectionsUrl(loc);
      if ($('header-directions-btn')) { $('header-directions-btn').href = mapsUrl; $('header-directions-btn').title = `Chỉ đường tới ${loc.address} trên Google Maps`; }
      if ($('footer-directions-link')) $('footer-directions-link').href = mapsUrl;
      if ($('store-address-text')) $('store-address-text').textContent = loc.address;
    }

    // ===== 4. HELPER GIAO DIỆN & ĐỌC DỮ LIỆU BAN ĐẦU =====
    function attachImageFallback(img, label) {
      if (!img || img.dataset.fallbackBound) return;
      img.dataset.fallbackBound = '1';
      img.addEventListener('error', () => { if (!img.dataset.fallbackApplied) { img.dataset.fallbackApplied = '1'; img.src = createFallbackSvgUri(label); } });
    }
    const syncBodyScrollLock = () => { // Khóa cuộn nền khi mở modal/giỏ
      const open = $('cart-drawer').classList.contains('is-open') || !$('quick-view-modal').hidden || !$('checkout-modal').hidden || !$('auth-modal').hidden;
      document.body.style.overflow = open ? 'hidden' : '';
    };
    const setModalOpen = (el, open) => { el.hidden = !open; syncBodyScrollLock(); };
    const setTabs = (btnA, btnB, panelA, panelB, firstActive) => {
      [[btnA, panelA, firstActive], [btnB, panelB, !firstActive]].forEach(([btn, panel, active]) => {
        btn.classList.toggle('is-active', active); btn.setAttribute('aria-selected', String(active)); panel.hidden = !active;
      });
    };
    const fillSummary = (prefix, totals) => { // Dùng chung cho giỏ hàng & checkout
      $(`${prefix}-qty`).textContent = `${totals.selectedQty} sản phẩm`;
      $(`${prefix}-subtotal`).textContent = formatVND(totals.subtotal);
      $(`${prefix}-discount-row`).hidden = totals.discount <= 0;
      if (totals.discount > 0) $(`${prefix}-discount`).textContent = `-${formatVND(totals.discount)}`;
      $(`${prefix}-shipping`).textContent = totals.selectedQty === 0 ? formatVND(0) : totals.shippingFee === 0 ? 'Miễn phí' : formatVND(totals.shippingFee);
      $(`${prefix}-total`).textContent = formatVND(totals.finalTotal);
    };
    function showToast(message, { actionLabel, onAction, duration = 3600 } = {}) { // Thông báo góc màn hình
      const box = $('toast-container'), toast = Object.assign(document.createElement('div'), { className: 'toast' });
      toast.appendChild(Object.assign(document.createElement('span'), { textContent: message }));
      let timer; const dismiss = () => { clearTimeout(timer); toast.remove(); };
      if (actionLabel && typeof onAction === 'function') {
        const btn = Object.assign(document.createElement('button'), { type: 'button', className: 'toast-action', textContent: actionLabel });
        btn.addEventListener('click', () => { onAction(); dismiss(); }); toast.appendChild(btn);
      }
      while (box.children.length >= 3) box.firstElementChild.remove();
      box.appendChild(toast); timer = setTimeout(dismiss, duration);
    }

    // Nạp giỏ hàng, voucher, người dùng và đơn hàng từ localStorage
    function loadInitialState() {
      const saved = ls.get(cartKey(), {});
      if (Array.isArray(saved.cart)) {
        const deduped = new Map();
        saved.cart.forEach((entry) => {
          const product = entry && productsMap.get(entry.productId); if (!product) return;
          const variant = product.variants.includes(entry.variant) ? entry.variant : product.variants[0];
          const qty = Math.max(1, Math.floor(Number(entry.qty) || 1)), key = makeCartKey(product.id, variant), prev = deduped.get(key);
          if (prev) { prev.qty += qty; prev.selected = prev.selected || entry.selected !== false; }
          else deduped.set(key, { key, productId: product.id, variant, qty, selected: entry.selected !== false });
        });
        state.cart = [...deduped.values()];
      }
      if (typeof saved.voucherCode === 'string') { const code = saved.voucherCode.trim().toUpperCase(); if (config.vouchers[code]) state.voucherCode = code; }
      const rawUsers = ls.get(usersKey(), []), rawOrders = ls.get(ordersKey(), []), sess = ls.get(sessionKey(), null);
      if (Array.isArray(rawUsers)) state.users = rawUsers.filter((u) => u && u.id && u.identifier);
      if (Array.isArray(rawOrders)) state.orders = rawOrders.filter((o) => o && o.id);
      if (sess && sess.userId && state.users.some((u) => u.id === sess.userId)) state.currentUserId = sess.userId;
    }

    // ===== 5. CÁC HÀM VẼ GIAO DIỆN (RENDER) =====
    function renderCategoryFilters() {
      const cats = ['Tất cả', ...new Set(products.map((p) => p.category).filter(Boolean))];
      if (!cats.includes(state.category)) state.category = 'Tất cả';
      $('category-filters').innerHTML = cats.map((cat) => `<button type="button" class="filter-chip${state.category === cat ? ' is-active' : ''}" data-category="${escapeHTML(cat)}" role="tab" aria-selected="${state.category === cat}">${escapeHTML(cat)}</button>`).join('');
    }
    function renderVoucherChips() {
      $('voucher-chips').innerHTML = Object.values(config.vouchers || {}).map((v) => {
        const rule = v.type === 'percent' ? ` (-${v.value}%)` : v.type === 'fixed' ? ` (-${Math.round(v.value / 1000)}k)` : '';
        const season = v.season && v.season !== 'Quanh năm' ? `<span class="voucher-chip-season">${escapeHTML(v.season)}</span>` : '';
        return `<button type="button" class="voucher-chip${v.memberOnly ? ' voucher-chip-member' : ''}" data-voucher="${escapeHTML(v.code)}" title="${escapeHTML(v.label || v.code)}">${escapeHTML(v.code)}${escapeHTML(rule)}${season}</button>`;
      }).join('');
    }
    function renderProducts() { // Vẽ danh sách thẻ sản phẩm
      const filtered = filterAndSortProducts(products, state), grid = $('product-grid');
      $('results-count').textContent = `Hiển thị ${filtered.length} sản phẩm`;
      $('empty-state').hidden = filtered.length > 0; grid.innerHTML = '';
      if (!filtered.length) return;
      const frag = document.createDocumentFragment();
      filtered.forEach((p) => {
        const pct = getDiscountPercent(p), card = Object.assign(document.createElement('article'), { className: 'product-card' });
        card.innerHTML = `<div class="card-media"><button type="button" class="card-image-btn" data-action="quick-view" data-id="${escapeHTML(p.id)}" aria-label="Xem nhanh ${escapeHTML(p.name)}"><img class="card-image" src="${escapeHTML(p.image)}" alt="${escapeHTML(p.name)}" loading="lazy" decoding="async" width="400" height="400" /></button><div class="card-badges">${p.tag ? `<span class="badge badge-tag">${escapeHTML(p.tag)}</span>` : ''}${pct > 0 ? `<span class="badge badge-sale">-${pct}%</span>` : ''}</div></div><div class="card-body"><div class="card-top-meta"><span>${escapeHTML(p.category)}</span><span class="card-rating">★ ${p.rating.toFixed(1)} (${p.sold})</span></div><button type="button" class="card-title-btn" data-action="quick-view" data-id="${escapeHTML(p.id)}">${escapeHTML(p.name)}</button><div class="card-variant-hint">${escapeHTML(p.variantLabel)}: ${escapeHTML(p.variants.join(', '))}</div><div class="card-footer"><div class="price-row"><span class="price-current">${formatVND(p.price)}</span>${p.originalPrice ? `<span class="price-original">${formatVND(p.originalPrice)}</span>` : ''}</div><button type="button" class="btn btn-add-card" data-action="quick-add" data-id="${escapeHTML(p.id)}">+ Thêm vào giỏ</button></div></div>`;
        attachImageFallback(card.querySelector('.card-image'), p.category); frag.appendChild(card);
      });
      grid.appendChild(frag);
    }
    function renderCart() { // Vẽ giỏ hàng, thanh Freeship và voucher
      const totals = calculateCartTotals(state.cart, productsMap, config, state.voucherCode, { isMember: Boolean(getCurrentUser()) });
      const hasItems = totals.totalRows > 0;
      $('cart-badge').textContent = String(totals.totalCartQty); $('header-cart-total').textContent = formatVND(totals.finalTotal); $('cart-drawer-count').textContent = `${totals.totalCartQty} sản phẩm`;
      $('cart-clear-btn').hidden = $('cart-select-bar').hidden = $('cart-footer').hidden = !hasItems; $('cart-empty').hidden = hasItems;

      $('freeship-banner').classList.toggle('is-unlocked', totals.freeshipUnlocked);
      $('freeship-bar-fill').style.width = `${totals.freeshipProgress}%`; $('freeship-track').setAttribute('aria-valuenow', String(totals.freeshipProgress));
      const fText = $('freeship-text');
      if (!hasItems) fText.textContent = `Mua thêm ${formatVND(config.freeshipThreshold)} để được miễn phí vận chuyển`;
      else if (!totals.selectedQty) fText.textContent = 'Chọn sản phẩm bên dưới để tính ưu đãi Freeship';
      else if (totals.freeshipUnlocked) fText.textContent = 'Đơn hàng của bạn đã được Miễn phí vận chuyển!';
      else fText.innerHTML = `Mua thêm <strong>${formatVND(totals.freeshipRemaining)}</strong> để được miễn phí vận chuyển`;

      const selectAll = $('cart-select-all');
      selectAll.checked = hasItems && totals.selectedRowsCount === totals.totalRows;
      selectAll.indeterminate = hasItems && totals.selectedRowsCount > 0 && totals.selectedRowsCount < totals.totalRows;
      $('cart-select-all-label').textContent = `Chọn tất cả (${totals.selectedRowsCount}/${totals.totalRows})`;

      const listEl = $('cart-items'); listEl.innerHTML = '';
      if (hasItems) {
        const frag = document.createDocumentFragment();
        state.cart.forEach((item) => {
          const p = productsMap.get(item.productId); if (!p) return;
          const row = Object.assign(document.createElement('div'), { className: 'cart-item' });
          row.innerHTML = `<div class="cart-item-check-wrap"><input type="checkbox" class="cart-item-checkbox" data-action="toggle-item" data-key="${escapeHTML(item.key)}" aria-label="Chọn ${escapeHTML(p.name)}" ${item.selected !== false ? 'checked' : ''} /></div><img class="cart-item-img" src="${escapeHTML(p.image)}" alt="${escapeHTML(p.name)}" loading="lazy" decoding="async" width="72" height="72" /><div class="cart-item-info"><div class="cart-item-head"><h3 class="cart-item-title">${escapeHTML(p.name)}</h3><button type="button" class="cart-item-remove" data-action="remove-item" data-key="${escapeHTML(item.key)}" aria-label="Xóa ${escapeHTML(p.name)}">Xóa</button></div><p class="cart-item-variant">${escapeHTML(p.variantLabel)}: ${escapeHTML(item.variant)}</p><div class="cart-item-bottom"><div class="qty-stepper cart-item-stepper"><button type="button" class="qty-btn" data-action="dec-qty" data-key="${escapeHTML(item.key)}" aria-label="Giảm số lượng ${escapeHTML(p.name)}">−</button><span class="qty-value">${item.qty}</span><button type="button" class="qty-btn" data-action="inc-qty" data-key="${escapeHTML(item.key)}" aria-label="Tăng số lượng ${escapeHTML(p.name)}">+</button></div><div class="cart-item-price-group"><span class="cart-item-line-total">${formatVND(p.price * item.qty)}</span><span class="cart-item-unit">${formatVND(p.price)}/sp</span></div></div></div>`;
          attachImageFallback(row.querySelector('.cart-item-img'), p.category); frag.appendChild(row);
        });
        listEl.appendChild(frag);
      }

      $('active-voucher-pill').hidden = !state.voucherCode;
      if (state.voucherCode) { const vInfo = config.vouchers[state.voucherCode]; $('active-voucher-code').textContent = vInfo ? `${vInfo.code} (${vInfo.label})` : state.voucherCode; }
      const vMsg = $('voucher-message'), feedback = state.voucherFeedback || (state.voucherCode && totals.voucherWarning ? { type: 'error', text: totals.voucherWarning } : null);
      vMsg.hidden = !feedback; if (feedback) { vMsg.textContent = feedback.text; vMsg.className = `voucher-message ${feedback.type === 'error' ? 'is-error' : 'is-success'}`; }
      fillSummary('summary', totals); $('checkout-open-btn').disabled = totals.selectedQty === 0;
    }
    function renderOrderHistory(user) { // Vẽ lịch sử đơn hàng của thành viên
      const orders = !user ? [] : state.backendMode === 'php' ? state.orders : state.orders.filter((o) => o.userId === user.id);
      $('acc-orders-count').textContent = String(orders.length); $('account-orders-empty').hidden = orders.length > 0;
      $('account-orders-list').innerHTML = orders.map((o) => {
        const items = Array.isArray(o.items) ? o.items.map((it) => `${escapeHTML(it.name)} (${escapeHTML(it.variant)}) ×${it.qty}`).join(', ') : '';
        const dateStr = o.createdAt ? new Date(o.createdAt).toLocaleString('vi-VN', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '';
        return `<div class="order-history-card"><div class="order-history-top"><span class="order-history-code">${escapeHTML(o.id)}</span><span class="order-history-status">Đã đặt</span></div><div class="order-history-meta">${escapeHTML(dateStr)} • ${escapeHTML(o.paymentLabel || 'COD')}</div><p class="order-history-items">${items}</p><div class="order-history-bottom"><span>${Number(o.totalQty || 0)} sản phẩm</span><strong>${formatVND(o.total || 0)}</strong></div></div>`;
      }).join('');
    }
    function renderAuthUI() { // Cập nhật header/banner/popup tài khoản
      const user = getCurrentUser(), loggedIn = Boolean(user);
      $('auth-disclaimer').textContent = state.backendMode === 'php' ? 'Tài khoản được bảo mật và lưu trên cơ sở dữ liệu MySQL (PHP).' : 'Tài khoản demo được lưu cục bộ trên trình duyệt của bạn.';
      $('auth-icon').hidden = $('member-banner-guest').hidden = $('checkout-login-hint').hidden = $('auth-guest-view').hidden = loggedIn;
      $('auth-avatar').hidden = $('member-banner-member').hidden = $('auth-account-view').hidden = !loggedIn;
      if (user) {
        const initial = String(user.name || '').trim().charAt(0).toUpperCase() || 'M';
        const parts = String(user.name || '').trim().split(/\s+/).filter(Boolean);
        $('auth-avatar').textContent = $('account-avatar-lg').textContent = initial;
        $('auth-btn-label').textContent = parts.length <= 1 ? (parts[0] || 'Tài khoản') : parts.slice(-2).join(' ');
        $('auth-open-btn').setAttribute('aria-label', `Tài khoản của ${user.name}`);
        $('member-banner-name').textContent = $('account-display-name').textContent = user.name;
        $('account-identifier-text').textContent = user.email || user.phone || user.identifier || '';
        $('profile-name').value = user.name || ''; $('profile-phone').value = user.phone || ''; $('profile-address').value = user.address || '';
      } else {
        $('auth-btn-label').textContent = 'Đăng nhập'; $('auth-open-btn').setAttribute('aria-label', 'Đăng nhập hoặc đăng ký thành viên');
      }
      renderOrderHistory(user);
    }

    // ===== 6. CÁC HÀM THAO TÁC (GIỎ HÀNG, VOUCHER, MODAL) =====
    function setCartDrawerOpen(open) {
      $('drawer-backdrop').hidden = !open; $('cart-drawer').classList.toggle('is-open', open);
      $('cart-drawer').setAttribute('aria-hidden', String(!open)); $('cart-open-btn').setAttribute('aria-expanded', String(open));
      syncBodyScrollLock();
    }
    function openAuthModal(preferredTab) {
      const user = getCurrentUser();
      if (user) { setTabs($('acc-tab-profile'), $('acc-tab-orders'), $('account-profile-panel'), $('account-orders-panel'), preferredTab !== 'orders'); $('profile-saved-msg').hidden = true; }
      else { state.authTab = preferredTab === 'register' ? 'register' : 'login'; setTabs($('auth-tab-login'), $('auth-tab-register'), $('login-form'), $('register-form'), state.authTab === 'login'); $('login-error').hidden = $('register-error').hidden = true; }
      renderAuthUI(); setModalOpen($('auth-modal'), true); $('auth-open-btn').setAttribute('aria-expanded', 'true');
      (user ? $('auth-close-btn') : state.authTab === 'register' ? $('reg-name') : $('login-identifier')).focus();
    }
    const closeAuthModal = () => { setModalOpen($('auth-modal'), false); $('auth-open-btn').setAttribute('aria-expanded', 'false'); state.returnToCheckout = false; };
    function addToCart(productId, variant, qty) { // Cộng dồn nếu đã có cùng biến thể
      const p = productsMap.get(productId); if (!p) return;
      const chosen = p.variants.includes(variant) ? variant : p.variants[0], addQty = Math.max(1, Math.floor(Number(qty) || 1));
      const key = makeCartKey(p.id, chosen), existing = state.cart.find((i) => i.key === key);
      if (existing) { existing.qty += addQty; existing.selected = true; } else state.cart.push({ key, productId: p.id, variant: chosen, qty: addQty, selected: true });
      saveCart(); renderCart(); showToast(`Đã thêm "${p.name}" (${chosen}) vào giỏ`, { actionLabel: 'Xem giỏ', onAction: () => setCartDrawerOpen(true) });
    }
    function removeCartItemWithUndo(key) { // Xóa 1 dòng và cho phép hoàn tác trong 4.5s
      const idx = state.cart.findIndex((i) => i.key === key); if (idx === -1) return;
      const [removed] = state.cart.splice(idx, 1), prevVoucher = state.voucherCode;
      if (!state.cart.length) { state.voucherCode = ''; state.voucherFeedback = null; }
      saveCart(); renderCart(); const p = productsMap.get(removed.productId);
      showToast(`Đã xóa "${p ? p.name : 'sản phẩm'}" khỏi giỏ`, {
        actionLabel: 'Hoàn tác', duration: 4500,
        onAction: () => {
          const ex = state.cart.find((i) => i.key === removed.key);
          if (ex) ex.qty += removed.qty; else state.cart.splice(Math.min(idx, state.cart.length), 0, removed);
          if (!state.voucherCode && prevVoucher) state.voucherCode = prevVoucher;
          saveCart(); renderCart();
        },
      });
    }
    function applyVoucherCode(rawCode) {
      const code = String(rawCode || '').trim().toUpperCase(), voucher = config.vouchers[code];
      if (!code) { state.voucherFeedback = { type: 'error', text: 'Vui lòng nhập mã giảm giá.' }; return renderCart(); }
      if (!voucher) { state.voucherFeedback = { type: 'error', text: `Mã "${code}" không hợp lệ. Thử: GIAM10, CHAO50 hoặc FREESHIP.` }; return renderCart(); }
      const preview = calculateCartTotals(state.cart, productsMap, config, code, { isMember: Boolean(getCurrentUser()) });
      if (preview.voucherWarning) {
        state.voucherFeedback = { type: 'error', text: preview.voucherWarning }; renderCart();
        if (voucher.memberOnly && !getCurrentUser()) showToast('Đăng nhập thành viên để dùng mã MEMBER15.', { actionLabel: 'Đăng nhập', onAction: () => openAuthModal('login') });
        return;
      }
      state.voucherCode = code; state.voucherFeedback = { type: 'success', text: `Đã áp dụng mã ${voucher.code}: ${voucher.label}.` };
      $('voucher-input').value = ''; saveCart(); renderCart();
    }
    function openQuickView(productId) { // Popup xem nhanh & chọn size/màu
      const p = productsMap.get(productId); if (!p) return;
      state.quickViewProductId = p.id; state.quickViewVariant = p.variants[0]; state.quickViewQty = 1;
      const img = $('qv-image'); img.src = p.image; img.alt = p.name; delete img.dataset.fallbackApplied; attachImageFallback(img, p.category);
      const pct = getDiscountPercent(p);
      $('qv-tag').hidden = !p.tag; if (p.tag) $('qv-tag').textContent = p.tag;
      $('qv-discount-badge').hidden = pct <= 0; if (pct > 0) $('qv-discount-badge').textContent = `-${pct}%`;
      $('qv-category').textContent = p.category; $('qv-title').textContent = p.name; $('qv-rating').textContent = p.rating.toFixed(1); $('qv-sold').textContent = String(p.sold);
      $('qv-price').textContent = formatVND(p.price); $('qv-original-price').hidden = !p.originalPrice; if (p.originalPrice) $('qv-original-price').textContent = formatVND(p.originalPrice);
      $('qv-description').textContent = p.description; $('qv-variant-label').textContent = `${p.variantLabel}: ${state.quickViewVariant}`; $('qv-qty-value').textContent = '1';
      const renderVariants = () => {
        $('qv-variants').innerHTML = '';
        p.variants.forEach((v) => {
          const btn = Object.assign(document.createElement('button'), { type: 'button', textContent: v, className: `variant-pill${v === state.quickViewVariant ? ' is-selected' : ''}` });
          btn.addEventListener('click', () => { state.quickViewVariant = v; $('qv-variant-label').textContent = `${p.variantLabel}: ${v}`; renderVariants(); });
          $('qv-variants').appendChild(btn);
        });
      };
      renderVariants(); setModalOpen($('quick-view-modal'), true); $('qv-close-btn').focus();
    }
    const clearCheckoutErrors = () => [['customer-name', 'error-name'], ['customer-phone', 'error-phone'], ['customer-address', 'error-address']].forEach(([inId, errId]) => { $(inId).classList.remove('is-invalid'); $(errId).hidden = true; $(errId).textContent = ''; });
    function openCheckoutModal() { // Popup đặt hàng (tự điền nếu đã đăng nhập)
      const user = getCurrentUser(), totals = calculateCartTotals(state.cart, productsMap, config, state.voucherCode, { isMember: Boolean(user) });
      if (totals.selectedQty === 0) return showToast('Vui lòng chọn ít nhất 1 sản phẩm để đặt hàng.');
      setCartDrawerOpen(false); clearCheckoutErrors(); $('checkout-form-view').hidden = false; $('checkout-success').hidden = true; $('checkout-login-hint').hidden = Boolean(user);
      if (user) { ['name', 'phone', 'address'].forEach((k) => { const el = $(`customer-${k}`); if (!el.value.trim() && user[k]) el.value = user[k]; }); }
      const listEl = $('checkout-items-list'); listEl.innerHTML = '';
      state.cart.forEach((item) => {
        const p = item.selected !== false && productsMap.get(item.productId); if (!p) return;
        const row = Object.assign(document.createElement('div'), { className: 'checkout-item-row', innerHTML: `<img src="${escapeHTML(p.image)}" alt="${escapeHTML(p.name)}" /><div class="checkout-item-meta"><strong>${escapeHTML(p.name)}</strong><span>${escapeHTML(item.variant)} × ${item.qty}</span></div><strong>${formatVND(p.price * item.qty)}</strong>` });
        attachImageFallback(row.querySelector('img'), p.category); listEl.appendChild(row);
      });
      fillSummary('checkout', totals); setModalOpen($('checkout-modal'), true); $('customer-name').focus();
    }
    const applyMemberVoucherShortcut = () => (state.cart.length ? (applyVoucherCode('MEMBER15'), setCartDrawerOpen(true)) : showToast('Hãy thêm sản phẩm vào giỏ rồi chọn mã MEMBER15 nhé!'));

    // ===== 7. GẮN SỰ KIỆN (EVENT LISTENERS) =====
    let searchTimer = null;
    on('search-input', 'input', (e) => { state.search = e.target.value; $('search-clear').hidden = !state.search.length; clearTimeout(searchTimer); searchTimer = setTimeout(renderProducts, 120); });
    on('search-clear', 'click', () => { state.search = $('search-input').value = ''; $('search-clear').hidden = true; renderProducts(); $('search-input').focus(); });
    on('category-filters', 'click', (e) => { const btn = e.target.closest('.filter-chip'); if (btn) { state.category = btn.dataset.category || 'Tất cả'; renderCategoryFilters(); renderProducts(); } });
    on('sort-select', 'change', (e) => { state.sortBy = e.target.value; renderProducts(); });
    on('reset-filters-btn', 'click', () => { state.search = $('search-input').value = ''; state.category = 'Tất cả'; state.sortBy = $('sort-select').value = 'featured'; $('search-clear').hidden = true; renderCategoryFilters(); renderProducts(); });

    on('product-grid', 'click', (e) => {
      const target = e.target.closest('[data-action]'); if (!target) return;
      if (target.dataset.action === 'quick-view') return openQuickView(target.dataset.id);
      if (target.dataset.action === 'quick-add') {
        const p = productsMap.get(target.dataset.id); if (!p) return;
        addToCart(p.id, p.variants[0], 1); target.classList.add('is-added'); target.textContent = '✓ Đã thêm';
        clearTimeout(target._addedTimer); target._addedTimer = setTimeout(() => { target.classList.remove('is-added'); target.textContent = '+ Thêm vào giỏ'; }, 900);
      }
    });

    const closeQuickView = () => { setModalOpen($('quick-view-modal'), false); state.quickViewProductId = null; };
    on('qv-close-btn', 'click', closeQuickView);
    on('quick-view-modal', 'click', (e) => { if (e.target === $('quick-view-modal')) closeQuickView(); });
    on('qv-qty-dec', 'click', () => { state.quickViewQty = Math.max(1, state.quickViewQty - 1); $('qv-qty-value').textContent = String(state.quickViewQty); });
    on('qv-qty-inc', 'click', () => { state.quickViewQty = Math.min(99, state.quickViewQty + 1); $('qv-qty-value').textContent = String(state.quickViewQty); });
    on('qv-add-btn', 'click', () => { if (state.quickViewProductId) { addToCart(state.quickViewProductId, state.quickViewVariant, state.quickViewQty); closeQuickView(); } });

    on('cart-open-btn', 'click', () => setCartDrawerOpen(true));
    ['cart-close-btn', 'drawer-backdrop', 'cart-empty-shop-btn'].forEach((id) => on(id, 'click', () => setCartDrawerOpen(false)));
    on('cart-select-all', 'change', (e) => { state.cart.forEach((i) => { i.selected = e.target.checked; }); saveCart(); renderCart(); });
    on('cart-clear-btn', 'click', () => {
      if (!state.cart.length) return;
      const snapCart = state.cart.map((i) => ({ ...i })), snapVoucher = state.voucherCode;
      state.cart = []; state.voucherCode = ''; state.voucherFeedback = null; saveCart(); renderCart();
      showToast('Đã xóa toàn bộ giỏ hàng', { actionLabel: 'Hoàn tác', duration: 4500, onAction: () => { state.cart = snapCart; state.voucherCode = snapVoucher; saveCart(); renderCart(); } });
    });
    on('cart-items', 'click', (e) => {
      const btn = e.target.closest('button[data-action]'); if (!btn) return;
      const { action, key } = btn.dataset; if (action === 'remove-item') return removeCartItemWithUndo(key);
      const item = state.cart.find((x) => x.key === key); if (!item) return;
      const next = item.qty + (action === 'inc-qty' ? 1 : -1); if (next <= 0) removeCartItemWithUndo(key); else { item.qty = next; saveCart(); renderCart(); }
    });
    on('cart-items', 'change', (e) => { const cb = e.target.closest('input[data-action="toggle-item"]'), item = cb && state.cart.find((i) => i.key === cb.dataset.key); if (item) { item.selected = cb.checked; saveCart(); renderCart(); } });
    on('voucher-form', 'submit', (e) => { e.preventDefault(); applyVoucherCode($('voucher-input').value); });
    on('voucher-chips', 'click', (e) => { const chip = e.target.closest('.voucher-chip'); if (chip?.dataset.voucher) { $('voucher-input').value = chip.dataset.voucher; applyVoucherCode(chip.dataset.voucher); } });
    on('voucher-remove-btn', 'click', () => { state.voucherCode = ''; state.voucherFeedback = null; saveCart(); renderCart(); });

    // Sự kiện đặt hàng / thanh toán
    on('checkout-open-btn', 'click', openCheckoutModal);
    ['checkout-close-btn', 'order-continue-btn'].forEach((id) => on(id, 'click', () => setModalOpen($('checkout-modal'), false)));
    on('checkout-modal', 'click', (e) => { if (e.target === $('checkout-modal')) setModalOpen($('checkout-modal'), false); });
    on('checkout-form', 'change', (e) => { if (e.target.name === 'paymentMethod') $('bank-transfer-note').hidden = e.target.value !== 'bank'; });
    on('checkout-form', 'submit', async (e) => {
      e.preventDefault(); clearCheckoutErrors();
      const name = $('customer-name').value.trim(), phone = $('customer-phone').value.trim().replace(/[\s.-]/g, ''), address = $('customer-address').value.trim(), note = $('customer-note').value.trim();
      let valid = true; const fail = (i, er, msg) => { $(i).classList.add('is-invalid'); $(er).textContent = msg; $(er).hidden = false; valid = false; };
      if (name.length < 2) fail('customer-name', 'error-name', 'Vui lòng nhập họ tên người nhận.');
      if (!isValidPhone(phone)) fail('customer-phone', 'error-phone', 'Số điện thoại không hợp lệ (cần 9–11 chữ số).');
      if (address.length < 5) fail('customer-address', 'error-address', 'Vui lòng nhập địa chỉ nhận hàng cụ thể.');
      if (!valid) return;

      const user = getCurrentUser(), totals = calculateCartTotals(state.cart, productsMap, config, state.voucherCode, { isMember: Boolean(user) });
      if (!totals.selectedQty) { setModalOpen($('checkout-modal'), false); return showToast('Giỏ hàng không có sản phẩm nào được chọn.'); }
      const paymentMethod = $('checkout-form').querySelector('input[name="paymentMethod"]:checked')?.value || 'cod';
      let paymentLabel = paymentMethod === 'bank' ? 'Chuyển khoản QR' : 'Thanh toán khi nhận hàng (COD)';
      let orderId = `#MC-${Math.floor(100000 + Math.random() * 900000)}`, paidTotal = totals.finalTotal;
      const orderedItems = state.cart.filter((i) => i.selected !== false && productsMap.has(i.productId)).map((i) => { const p = productsMap.get(i.productId); return { productId: p.id, name: p.name, variant: i.variant, qty: i.qty, price: p.price }; });

      if (state.backendMode === 'php') {
        const btn = $('checkout-submit-btn'); btn.disabled = true; btn.textContent = 'Đang xử lý đơn hàng...';
        try {
          const data = await apiPost('api/don_hang.php', { customerName: name, customerPhone: phone, customerAddress: address, customerNote: note, paymentMethod, voucherCode: totals.appliedVoucher?.code || '', items: orderedItems.map(({ productId, variant, qty }) => ({ productId, variant, qty })) });
          orderId = data.order.id; paymentLabel = data.order.paymentLabel || paymentLabel; paidTotal = Number(data.order.total ?? paidTotal);
          if (user && Array.isArray(data.orders)) { state.orders = data.orders; user.phone = user.phone || phone; user.address = user.address || address; renderAuthUI(); }
        } catch (err) { return showToast(err.message || 'Không thể đặt hàng lúc này.'); } finally { btn.disabled = false; btn.textContent = 'Xác nhận đặt hàng'; }
      } else if (user) {
        state.orders.unshift({ id: orderId, userId: user.id, createdAt: new Date().toISOString(), items: orderedItems, totalQty: totals.selectedQty, subtotal: totals.subtotal, discount: totals.discount, shippingFee: totals.shippingFee, total: totals.finalTotal, paymentLabel, customerName: name, customerPhone: phone, customerAddress: address, voucherCode: totals.appliedVoucher?.code || '' });
        ls.set(ordersKey(), state.orders); if (!user.phone || !user.address) { user.phone = user.phone || phone; user.address = user.address || address; ls.set(usersKey(), state.users); } renderAuthUI();
      }
      $('order-code').textContent = orderId; $('order-customer-name').textContent = name; $('order-customer-phone').textContent = phone; $('order-customer-address').textContent = address; $('order-payment-label').textContent = paymentLabel; $('order-total-paid').textContent = formatVND(paidTotal);
      state.cart = state.cart.filter((i) => i.selected === false); if (!state.cart.length) { state.voucherCode = ''; state.voucherFeedback = null; } saveCart(); renderCart();
      $('checkout-form').reset(); $('bank-transfer-note').hidden = $('checkout-form-view').hidden = true; $('checkout-success').hidden = false;
    });

    // Sự kiện tài khoản (mở/đóng modal, chuyển tab, đăng nhập, đăng ký, hồ sơ, đăng xuất)
    on('auth-open-btn', 'click', () => openAuthModal('login')); on('auth-close-btn', 'click', closeAuthModal);
    on('auth-modal', 'click', (e) => { if (e.target === $('auth-modal')) closeAuthModal(); });
    on('auth-tab-login', 'click', () => { state.authTab = 'login'; setTabs($('auth-tab-login'), $('auth-tab-register'), $('login-form'), $('register-form'), true); });
    on('auth-tab-register', 'click', () => { state.authTab = 'register'; setTabs($('auth-tab-login'), $('auth-tab-register'), $('login-form'), $('register-form'), false); });
    on('acc-tab-profile', 'click', () => { setTabs($('acc-tab-profile'), $('acc-tab-orders'), $('account-profile-panel'), $('account-orders-panel'), true); $('profile-saved-msg').hidden = true; });
    on('acc-tab-orders', 'click', () => setTabs($('acc-tab-profile'), $('acc-tab-orders'), $('account-profile-panel'), $('account-orders-panel'), false));
    on('banner-register-btn', 'click', () => openAuthModal('register')); on('banner-login-btn', 'click', () => openAuthModal('login')); on('banner-account-btn', 'click', () => openAuthModal('orders'));
    on('banner-apply-member-voucher', 'click', applyMemberVoucherShortcut); on('account-apply-voucher-btn', 'click', () => { closeAuthModal(); applyMemberVoucherShortcut(); });
    on('checkout-login-btn', 'click', () => { state.returnToCheckout = true; $('checkout-modal').hidden = true; openAuthModal('login'); });

    on('login-form', 'submit', async (e) => {
      e.preventDefault(); $('login-error').hidden = true;
      const identifier = normalizeIdentifier($('login-identifier').value), password = $('login-password').value, showErr = (m) => { $('login-error').textContent = m; $('login-error').hidden = false; };
      if (!identifier || !password) return showErr('Vui lòng nhập đầy đủ SĐT/Email và mật khẩu.');
      const resumeCheckout = state.returnToCheckout; let loggedUser = null;
      if (state.backendMode === 'php') {
        try { const d = await apiPost('api/tai_khoan.php', { action: 'login', identifier, password }); state.phpUser = loggedUser = d.user; state.orders = Array.isArray(d.orders) ? d.orders : []; } catch (err) { return showErr(err.message); }
      } else {
        loggedUser = state.users.find((u) => u.identifier === identifier && u.password === password);
        if (!loggedUser) return showErr('Thông tin đăng nhập chưa đúng hoặc tài khoản chưa tồn tại.');
        state.currentUserId = loggedUser.id; ls.set(sessionKey(), { userId: loggedUser.id });
      }
      $('login-form').reset(); renderAuthUI(); renderCart(); closeAuthModal(); resumeCheckout ? openCheckoutModal() : showToast(`Đăng nhập thành công! Xin chào ${loggedUser.name}.`);
    });
    on('register-form', 'submit', async (e) => {
      e.preventDefault(); $('register-error').hidden = true;
      const check = validateRegistration({ name: $('reg-name').value, identifier: $('reg-identifier').value, password: $('reg-password').value }), showErr = (m) => { $('register-error').textContent = m; $('register-error').hidden = false; };
      if (!check.valid) return showErr(check.error);
      const resumeCheckout = state.returnToCheckout, address = $('reg-address').value.trim(), password = $('reg-password').value;
      if (state.backendMode === 'php') {
        try { const d = await apiPost('api/tai_khoan.php', { action: 'register', name: check.name, identifier: check.normalizedIdentifier, password, address }); state.phpUser = d.user; state.orders = Array.isArray(d.orders) ? d.orders : []; } catch (err) { return showErr(err.message); }
      } else {
        if (state.users.some((u) => u.identifier === check.normalizedIdentifier)) return showErr('SĐT hoặc Email này đã được đăng ký trước đó.');
        const newUser = { id: `usr_${Date.now()}`, name: check.name, identifier: check.normalizedIdentifier, phone: check.phone, email: check.email, address, password, createdAt: new Date().toISOString() };
        state.users.push(newUser); state.currentUserId = newUser.id; ls.set(usersKey(), state.users); ls.set(sessionKey(), { userId: newUser.id });
      }
      $('register-form').reset(); renderAuthUI(); renderCart(); closeAuthModal();
      resumeCheckout ? openCheckoutModal() : showToast('Đăng ký thành công! Bạn đã nhận mã MEMBER15 (-15%).', { actionLabel: 'Dùng MEMBER15', duration: 4500, onAction: applyMemberVoucherShortcut });
    });
    on('profile-form', 'submit', async (e) => {
      e.preventDefault(); const user = getCurrentUser(); if (!user) return;
      const name = $('profile-name').value.trim(), phone = $('profile-phone').value.trim().replace(/[\s.-]/g, ''), address = $('profile-address').value.trim();
      if (name.length < 2) return showToast('Họ tên cần tối thiểu 2 ký tự.');
      if (phone && !isValidPhone(phone)) return showToast('Số điện thoại mặc định cần có 9–11 chữ số.');
      if (state.backendMode === 'php') { try { state.phpUser = (await apiPost('api/tai_khoan.php', { action: 'profile', name, phone, address })).user; } catch (err) { return showToast(err.message); } }
      else { Object.assign(user, { name, phone, address }); ls.set(usersKey(), state.users); }
      renderAuthUI(); $('profile-saved-msg').hidden = false;
    });
    on('logout-btn', 'click', async () => {
      if (state.backendMode === 'php') { try { await apiPost('api/tai_khoan.php', { action: 'logout' }); } catch {} state.phpUser = null; state.orders = []; }
      else { state.currentUserId = null; ls.set(sessionKey(), null); }
      if (config.vouchers[state.voucherCode]?.memberOnly) { state.voucherCode = ''; state.voucherFeedback = null; saveCart(); }
      renderAuthUI(); renderCart(); closeAuthModal(); showToast('Đã đăng xuất tài khoản.');
    });

    // Nhấn phím Escape để đóng modal hoặc giỏ hàng
    document.addEventListener('keydown', (e) => {
      if (e.key !== 'Escape') return;
      if (!$('auth-modal').hidden) closeAuthModal();
      else if (!$('checkout-modal').hidden) setModalOpen($('checkout-modal'), false);
      else if (!$('quick-view-modal').hidden) closeQuickView();
      else if ($('cart-drawer').classList.contains('is-open')) setCartDrawerOpen(false);
    });

    // ===== 8. TỰ DÒ BACKEND PHP & CHẠY KHỞI TẠO =====
    async function initBackend() {
      const ctrl = typeof AbortController !== 'undefined' ? new AbortController() : null;
      const timer = ctrl ? setTimeout(() => ctrl.abort(), 3000) : null;
      try {
        const res = await fetch('api/khoi_tao_du_lieu.php', { credentials: 'same-origin', cache: 'no-store', signal: ctrl?.signal });
        if (!(res.headers.get('content-type') || '').includes('application/json')) return;
        const data = await res.json();
        if (res.status === 503 && data?.needsSetup) { $('setup-notice').hidden = false; return; }
        if (!res.ok || !data?.ok || data.mode !== 'php') return;
        state.backendMode = 'php'; state.phpUser = data.user || null; state.orders = Array.isArray(data.orders) ? data.orders : [];
        if (Array.isArray(data.products)) { products = indexProducts(data.products); productsMap.clear(); products.forEach((p) => productsMap.set(p.id, p)); }
        if (data.config) Object.assign(config, data.config);
        const prevLen = state.cart.length; state.cart = state.cart.filter((i) => productsMap.has(i.productId));
        if (state.voucherCode && !config.vouchers[state.voucherCode]) state.voucherCode = '';
        if (state.cart.length !== prevLen || !state.voucherCode) saveCart();
        renderCategoryFilters(); renderVoucherChips(); renderProducts(); renderAuthUI(); renderCart();
      } catch {} finally { if (timer) clearTimeout(timer); }
    }

    initThemeAndDirections(); loadInitialState(); renderCategoryFilters(); renderVoucherChips(); renderProducts(); renderAuthUI(); renderCart(); initBackend();
  });
})(typeof window !== 'undefined' ? window : globalThis);