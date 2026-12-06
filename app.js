(function (root) {
  'use strict';

  /**
   * Normalize Vietnamese strings for accent-insensitive search.
   */
  function normalizeVN(str) {
    return String(str || '')
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .replace(/đ/g, 'd')
      .replace(/Đ/g, 'D')
      .toLowerCase()
      .trim();
  }

  /**
   * Format an integer amount as Vietnamese Dong (e.g. 249.000₫).
   */
  function formatVND(amount) {
    const num = Math.round(Number(amount) || 0);
    const sign = num < 0 ? '-' : '';
    const digits = String(Math.abs(num)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    return `${sign}${digits}₫`;
  }

  /**
   * Escape HTML special characters before inserting untrusted text in templates.
   */
  function escapeHTML(str) {
    return String(str || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function getDiscountPercent(product) {
    if (!product || !product.originalPrice || product.originalPrice <= product.price) {
      return 0;
    }
    return Math.round(((product.originalPrice - product.price) / product.originalPrice) * 100);
  }

  function makeCartKey(productId, variant) {
    return `${productId}__${variant || 'default'}`;
  }

  function normalizeIdentifier(str) {
    const trimmed = String(str || '').trim();
    if (!trimmed) return '';
    if (trimmed.includes('@')) {
      return trimmed.toLowerCase();
    }
    return trimmed.replace(/[\s.-]+/g, '');
  }

  function isValidEmail(str) {
    return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(String(str || '').trim());
  }

  function isValidPhone(str) {
    const cleaned = String(str || '').trim().replace(/[\s.-]+/g, '');
    return /^\d{9,11}$/.test(cleaned);
  }

  /**
   * Validate member registration fields cleanly.
   */
  function validateRegistration(input) {
    const data = input || {};
    const name = String(data.name || '').trim();
    const rawIdentifier = String(data.identifier || '').trim();
    const password = String(data.password || '');

    if (name.length < 2) {
      return { valid: false, error: 'Vui lòng nhập họ và tên (tối thiểu 2 ký tự).' };
    }

    const normalized = normalizeIdentifier(rawIdentifier);
    const emailMatch = isValidEmail(normalized);
    const phoneMatch = isValidPhone(normalized);
    if (!emailMatch && !phoneMatch) {
      return {
        valid: false,
        error: 'Vui lòng nhập số điện thoại (9–11 chữ số) hoặc email hợp lệ.',
      };
    }

    if (password.length < 6) {
      return { valid: false, error: 'Mật khẩu cần có tối thiểu 6 ký tự.' };
    }

    return {
      valid: true,
      error: '',
      name,
      normalizedIdentifier: normalized,
      email: emailMatch ? normalized : '',
      phone: phoneMatch ? normalized : '',
    };
  }

  function getProductFromMap(productsMap, productId) {
    if (!productsMap) return null;
    if (typeof productsMap.get === 'function') {
      return productsMap.get(productId) || null;
    }
    return productsMap[productId] || null;
  }

  function getTodayISO() {
    const d = new Date();
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${y}-${m}-${day}`;
  }

  /**
   * Calculate cart quantities, subtotal, voucher discount, shipping fee, and freeship progress.
   */
  function calculateCartTotals(cart, productsMap, config, voucherCode, options) {
    const safeCart = Array.isArray(cart) ? cart : [];
    const safeConfig = config || {};
    const freeshipThreshold = Number(safeConfig.freeshipThreshold ?? 500000);
    const defaultShippingFee = Number(safeConfig.defaultShippingFee ?? 30000);
    const vouchers = safeConfig.vouchers || {};
    const isMember =
      typeof options === 'boolean' ? options : Boolean(options && options.isMember);
    const today =
      options && typeof options === 'object' && options.today ? String(options.today) : getTodayISO();

    let totalCartQty = 0;
    let totalRows = 0;
    let selectedQty = 0;
    let selectedRowsCount = 0;
    let subtotal = 0;

    for (let i = 0; i < safeCart.length; i += 1) {
      const item = safeCart[i];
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

    let appliedVoucher = null;
    let discount = 0;
    let voucherValid = false;
    let voucherWarning = '';

    if (rawCode) {
      if (!voucher) {
        voucherWarning = `Mã "${rawCode}" không tồn tại hoặc đã hết hạn.`;
      } else if (voucher.startsAt && today < String(voucher.startsAt)) {
        voucherWarning = `Mã ${voucher.code} chưa bắt đầu (hiệu lực từ ${voucher.startsAt}).`;
      } else if (voucher.endsAt && today > String(voucher.endsAt)) {
        voucherWarning = `Mã ${voucher.code} đã hết hạn áp dụng.`;
      } else if (voucher.memberOnly && !isMember) {
        voucherWarning = `Mã ${voucher.code} chỉ áp dụng cho thành viên đã đăng nhập.`;
      } else if (selectedQty === 0) {
        voucherWarning = 'Hãy chọn ít nhất 1 sản phẩm trong giỏ để áp dụng mã.';
      } else if (subtotal < Number(voucher.minSubtotal || 0)) {
        const missing = Number(voucher.minSubtotal) - subtotal;
        voucherWarning = `Mã ${voucher.code} áp dụng cho đơn từ ${formatVND(voucher.minSubtotal)} (cần thêm ${formatVND(missing)}).`;
      } else {
        voucherValid = true;
        appliedVoucher = voucher;
        if (voucher.type === 'percent') {
          discount = Math.round((subtotal * Number(voucher.value || 0)) / 100);
          if (voucher.maxDiscount) {
            discount = Math.min(discount, Number(voucher.maxDiscount));
          }
        } else if (voucher.type === 'fixed') {
          discount = Number(voucher.value || 0);
        }
        discount = Math.min(subtotal, Math.max(0, discount));
      }
    }

    let shippingFee = 0;
    if (selectedQty > 0) {
      const hasFreeshipVoucher = Boolean(appliedVoucher && appliedVoucher.type === 'freeship');
      if (subtotal >= freeshipThreshold || hasFreeshipVoucher) {
        shippingFee = 0;
      } else {
        shippingFee = defaultShippingFee;
      }
    }

    const finalTotal = Math.max(0, subtotal - discount) + shippingFee;
    const freeshipRemaining = Math.max(0, freeshipThreshold - subtotal);
    const hasFreeshipVoucher = Boolean(appliedVoucher && appliedVoucher.type === 'freeship');
    const freeshipUnlocked = selectedQty > 0 && (freeshipRemaining === 0 || hasFreeshipVoucher);

    let freeshipProgress = 0;
    if (selectedQty > 0) {
      if (freeshipUnlocked) {
        freeshipProgress = 100;
      } else if (freeshipThreshold > 0) {
        freeshipProgress = Math.min(100, Math.round((subtotal / freeshipThreshold) * 100));
      }
    }

    return {
      totalCartQty,
      totalRows,
      selectedQty,
      selectedRowsCount,
      subtotal,
      discount,
      shippingFee,
      finalTotal,
      freeshipRemaining,
      freeshipProgress,
      freeshipUnlocked,
      appliedVoucher,
      voucherValid,
      voucherWarning,
    };
  }

  /**
   * Filter and sort catalog products cleanly without mutating the source array.
   */
  function filterAndSortProducts(products, options) {
    const list = Array.isArray(products) ? products : [];
    const opts = options || {};
    const query = normalizeVN(opts.search || '');
    const category = opts.category || 'Tất cả';
    const sortBy = opts.sortBy || 'featured';

    const filtered = list.filter((product) => {
      if (category !== 'Tất cả' && product.category !== category) {
        return false;
      }
      if (!query) return true;

      const haystack = normalizeVN(
        `${product.name} ${product.category} ${product.tag || ''}`
      );
      return haystack.includes(query);
    });

    if (sortBy === 'price-asc') {
      return [...filtered].sort((a, b) => a.price - b.price);
    }
    if (sortBy === 'price-desc') {
      return [...filtered].sort((a, b) => b.price - a.price);
    }
    if (sortBy === 'discount') {
      return [...filtered].sort((a, b) => {
        const diff = getDiscountPercent(b) - getDiscountPercent(a);
        return diff !== 0 ? diff : b.sold - a.sold;
      });
    }
    return filtered;
  }

  function createFallbackSvgUri(label) {
    const safeLabel = String(label || 'MỘC').slice(0, 18);
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="400" height="400" viewBox="0 0 400 400"><rect width="400" height="400" fill="#f5f4f0"/><rect x="135" y="135" width="130" height="130" rx="20" fill="#e7e5e0"/><text x="200" y="208" font-family="sans-serif" font-size="22" font-weight="700" fill="#6b7280" text-anchor="middle">${escapeHTML(safeLabel)}</text></svg>`;
    return `data:image/svg+xml;charset=UTF-8,${encodeURIComponent(svg)}`;
  }

  // Export pure functions for Node verification
  if (typeof module !== 'undefined' && module.exports) {
    module.exports = {
      normalizeVN,
      formatVND,
      escapeHTML,
      getDiscountPercent,
      makeCartKey,
      normalizeIdentifier,
      isValidEmail,
      isValidPhone,
      validateRegistration,
      calculateCartTotals,
      filterAndSortProducts,
    };
  }

  if (typeof document === 'undefined') {
    return;
  }

  // Browser App Initialization
  document.addEventListener('DOMContentLoaded', () => {
    const baseConfig = root.SHOP_CONFIG || {};
    const config = {
      ...baseConfig,
      vouchers: { ...(baseConfig.vouchers || {}) },
    };
    let products = Array.isArray(root.SHOP_PRODUCTS) ? [...root.SHOP_PRODUCTS] : [];
    const productsMap = new Map(products.map((p) => [p.id, p]));

    const state = {
      backendMode: 'local', // 'local' | 'php'
      phpUser: null,
      search: '',
      category: 'Tất cả',
      sortBy: 'featured',
      cart: [],
      voucherCode: '',
      voucherInputDraft: '',
      voucherFeedback: null, // { type: 'error' | 'success', text: string }
      quickViewProductId: null,
      quickViewVariant: '',
      quickViewQty: 1,
      users: [],
      currentUserId: null,
      orders: [],
      authTab: 'login',
      accountTab: 'profile',
      returnToCheckout: false,
    };

    const dom = {
      searchInput: document.getElementById('search-input'),
      searchClear: document.getElementById('search-clear'),
      adminLink: document.getElementById('admin-link'),
      setupNotice: document.getElementById('setup-notice'),
      authOpenBtn: document.getElementById('auth-open-btn'),
      authIcon: document.getElementById('auth-icon'),
      authAvatar: document.getElementById('auth-avatar'),
      authBtnLabel: document.getElementById('auth-btn-label'),
      cartOpenBtn: document.getElementById('cart-open-btn'),
      cartBadge: document.getElementById('cart-badge'),
      headerCartTotal: document.getElementById('header-cart-total'),

      categoryFilters: document.getElementById('category-filters'),
      resultsCount: document.getElementById('results-count'),
      sortSelect: document.getElementById('sort-select'),
      productGrid: document.getElementById('product-grid'),
      emptyState: document.getElementById('empty-state'),
      resetFiltersBtn: document.getElementById('reset-filters-btn'),

      memberBannerGuest: document.getElementById('member-banner-guest'),
      memberBannerMember: document.getElementById('member-banner-member'),
      memberBannerName: document.getElementById('member-banner-name'),
      bannerRegisterBtn: document.getElementById('banner-register-btn'),
      bannerLoginBtn: document.getElementById('banner-login-btn'),
      bannerApplyMemberVoucher: document.getElementById('banner-apply-member-voucher'),
      bannerAccountBtn: document.getElementById('banner-account-btn'),

      quickViewModal: document.getElementById('quick-view-modal'),
      qvCloseBtn: document.getElementById('qv-close-btn'),
      qvImage: document.getElementById('qv-image'),
      qvTag: document.getElementById('qv-tag'),
      qvDiscountBadge: document.getElementById('qv-discount-badge'),
      qvCategory: document.getElementById('qv-category'),
      qvTitle: document.getElementById('qv-title'),
      qvRating: document.getElementById('qv-rating'),
      qvSold: document.getElementById('qv-sold'),
      qvPrice: document.getElementById('qv-price'),
      qvOriginalPrice: document.getElementById('qv-original-price'),
      qvDescription: document.getElementById('qv-description'),
      qvVariantLabel: document.getElementById('qv-variant-label'),
      qvVariants: document.getElementById('qv-variants'),
      qvQtyDec: document.getElementById('qv-qty-dec'),
      qvQtyValue: document.getElementById('qv-qty-value'),
      qvQtyInc: document.getElementById('qv-qty-inc'),
      qvAddBtn: document.getElementById('qv-add-btn'),

      drawerBackdrop: document.getElementById('drawer-backdrop'),
      cartDrawer: document.getElementById('cart-drawer'),
      cartDrawerCount: document.getElementById('cart-drawer-count'),
      cartClearBtn: document.getElementById('cart-clear-btn'),
      cartCloseBtn: document.getElementById('cart-close-btn'),
      freeshipBanner: document.getElementById('freeship-banner'),
      freeshipText: document.getElementById('freeship-text'),
      freeshipBarFill: document.getElementById('freeship-bar-fill'),
      freeshipTrack: document.querySelector('.freeship-track'),
      cartSelectBar: document.getElementById('cart-select-bar'),
      cartSelectAll: document.getElementById('cart-select-all'),
      cartSelectAllLabel: document.getElementById('cart-select-all-label'),
      cartItems: document.getElementById('cart-items'),
      cartEmpty: document.getElementById('cart-empty'),
      cartEmptyShopBtn: document.getElementById('cart-empty-shop-btn'),
      cartFooter: document.getElementById('cart-footer'),

      voucherForm: document.getElementById('voucher-form'),
      voucherInput: document.getElementById('voucher-input'),
      voucherChips: document.getElementById('voucher-chips'),
      activeVoucherPill: document.getElementById('active-voucher-pill'),
      activeVoucherCode: document.getElementById('active-voucher-code'),
      voucherRemoveBtn: document.getElementById('voucher-remove-btn'),
      voucherMessage: document.getElementById('voucher-message'),

      summaryQty: document.getElementById('summary-qty'),
      summarySubtotal: document.getElementById('summary-subtotal'),
      summaryDiscountRow: document.getElementById('summary-discount-row'),
      summaryDiscount: document.getElementById('summary-discount'),
      summaryShipping: document.getElementById('summary-shipping'),
      summaryTotal: document.getElementById('summary-total'),
      checkoutOpenBtn: document.getElementById('checkout-open-btn'),

      checkoutModal: document.getElementById('checkout-modal'),
      checkoutCloseBtn: document.getElementById('checkout-close-btn'),
      checkoutFormView: document.getElementById('checkout-form-view'),
      checkoutForm: document.getElementById('checkout-form'),
      checkoutLoginHint: document.getElementById('checkout-login-hint'),
      checkoutLoginBtn: document.getElementById('checkout-login-btn'),
      customerName: document.getElementById('customer-name'),
      customerPhone: document.getElementById('customer-phone'),
      customerAddress: document.getElementById('customer-address'),
      customerNote: document.getElementById('customer-note'),
      errorName: document.getElementById('error-name'),
      errorPhone: document.getElementById('error-phone'),
      errorAddress: document.getElementById('error-address'),
      bankTransferNote: document.getElementById('bank-transfer-note'),
      checkoutItemsList: document.getElementById('checkout-items-list'),
      checkoutSummaryQty: document.getElementById('checkout-summary-qty'),
      checkoutSubtotal: document.getElementById('checkout-subtotal'),
      checkoutDiscountRow: document.getElementById('checkout-discount-row'),
      checkoutDiscount: document.getElementById('checkout-discount'),
      checkoutShipping: document.getElementById('checkout-shipping'),
      checkoutTotal: document.getElementById('checkout-total'),
      checkoutSubmitBtn: document.getElementById('checkout-submit-btn'),

      checkoutSuccess: document.getElementById('checkout-success'),
      orderCode: document.getElementById('order-code'),
      orderCustomerName: document.getElementById('order-customer-name'),
      orderCustomerPhone: document.getElementById('order-customer-phone'),
      orderCustomerAddress: document.getElementById('order-customer-address'),
      orderPaymentLabel: document.getElementById('order-payment-label'),
      orderTotalPaid: document.getElementById('order-total-paid'),
      orderContinueBtn: document.getElementById('order-continue-btn'),

      authModal: document.getElementById('auth-modal'),
      authCloseBtn: document.getElementById('auth-close-btn'),
      authGuestView: document.getElementById('auth-guest-view'),
      authTabLogin: document.getElementById('auth-tab-login'),
      authTabRegister: document.getElementById('auth-tab-register'),
      loginForm: document.getElementById('login-form'),
      loginIdentifier: document.getElementById('login-identifier'),
      loginPassword: document.getElementById('login-password'),
      loginError: document.getElementById('login-error'),
      registerForm: document.getElementById('register-form'),
      regName: document.getElementById('reg-name'),
      regIdentifier: document.getElementById('reg-identifier'),
      regPassword: document.getElementById('reg-password'),
      regAddress: document.getElementById('reg-address'),
      registerError: document.getElementById('register-error'),
      authDisclaimer: document.getElementById('auth-disclaimer'),

      authAccountView: document.getElementById('auth-account-view'),
      accountAvatarLg: document.getElementById('account-avatar-lg'),
      accountDisplayName: document.getElementById('account-display-name'),
      accountIdentifierText: document.getElementById('account-identifier-text'),
      logoutBtn: document.getElementById('logout-btn'),
      accTabProfile: document.getElementById('acc-tab-profile'),
      accTabOrders: document.getElementById('acc-tab-orders'),
      accOrdersCount: document.getElementById('acc-orders-count'),
      accountProfilePanel: document.getElementById('account-profile-panel'),
      accountApplyVoucherBtn: document.getElementById('account-apply-voucher-btn'),
      profileForm: document.getElementById('profile-form'),
      profileName: document.getElementById('profile-name'),
      profilePhone: document.getElementById('profile-phone'),
      profileAddress: document.getElementById('profile-address'),
      profileSavedMsg: document.getElementById('profile-saved-msg'),
      accountOrdersPanel: document.getElementById('account-orders-panel'),
      accountOrdersList: document.getElementById('account-orders-list'),
      accountOrdersEmpty: document.getElementById('account-orders-empty'),

      toastContainer: document.getElementById('toast-container'),
    };

    function attachImageFallback(imgEl, label) {
      if (!imgEl || imgEl.dataset.fallbackBound) return;
      imgEl.dataset.fallbackBound = '1';
      imgEl.addEventListener('error', () => {
        if (imgEl.dataset.fallbackApplied) return;
        imgEl.dataset.fallbackApplied = '1';
        imgEl.src = createFallbackSvgUri(label);
      });
    }

    function loadState() {
      try {
        const raw = localStorage.getItem(config.storageKey || 'moc_studio_cart_v1');
        if (!raw) return;
        const parsed = JSON.parse(raw);
        if (Array.isArray(parsed.cart)) {
          const deduped = new Map();
          parsed.cart.forEach((entry) => {
            if (!entry || !productsMap.has(entry.productId)) return;
            const product = productsMap.get(entry.productId);
            const validVariant = product.variants.includes(entry.variant)
              ? entry.variant
              : product.variants[0];
            const qty = Math.max(1, Math.floor(Number(entry.qty) || 1));
            const key = makeCartKey(product.id, validVariant);
            const existing = deduped.get(key);
            if (existing) {
              existing.qty += qty;
              existing.selected = existing.selected || entry.selected !== false;
            } else {
              deduped.set(key, {
                key,
                productId: product.id,
                variant: validVariant,
                qty,
                selected: entry.selected !== false,
              });
            }
          });
          state.cart = Array.from(deduped.values());
        }
        if (typeof parsed.voucherCode === 'string') {
          const code = parsed.voucherCode.trim().toUpperCase();
          if (config.vouchers && config.vouchers[code]) {
            state.voucherCode = code;
          }
        }
      } catch (_err) {
        state.cart = [];
        state.voucherCode = '';
      }
    }

    function saveState() {
      try {
        localStorage.setItem(
          config.storageKey || 'moc_studio_cart_v1',
          JSON.stringify({
            cart: state.cart,
            voucherCode: state.voucherCode,
          })
        );
      } catch (_err) {
        // Ignore storage quota/private mode failures cleanly
      }
    }

    function getCurrentUser() {
      if (state.backendMode === 'php') {
        return state.phpUser || null;
      }
      if (!state.currentUserId) return null;
      return state.users.find((u) => u.id === state.currentUserId) || null;
    }

    async function apiPost(url, payload) {
      const res = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
        },
        body: JSON.stringify(payload || {}),
      });
      const contentType = res.headers.get('content-type') || '';
      if (!contentType.includes('application/json')) {
        throw new Error('Máy chủ không phản hồi JSON.');
      }
      const data = await res.json();
      if (!res.ok || !data.ok) {
        throw new Error(data.message || 'Có lỗi xảy ra, vui lòng thử lại.');
      }
      return data;
    }

    function syncCatalogData(newProducts, newConfig) {
      if (Array.isArray(newProducts)) {
        products = newProducts;
        productsMap.clear();
        products.forEach((p) => productsMap.set(p.id, p));
      }
      if (newConfig && typeof newConfig === 'object') {
        if (newConfig.freeshipThreshold !== undefined) {
          config.freeshipThreshold = Number(newConfig.freeshipThreshold);
        }
        if (newConfig.defaultShippingFee !== undefined) {
          config.defaultShippingFee = Number(newConfig.defaultShippingFee);
        }
        if (newConfig.vouchers && typeof newConfig.vouchers === 'object') {
          config.vouchers = newConfig.vouchers;
        }
      }
    }

    function renderCategoryFilters() {
      const categories = ['Tất cả'];
      const seen = new Set(categories);
      products.forEach((p) => {
        if (p.category && !seen.has(p.category)) {
          seen.add(p.category);
          categories.push(p.category);
        }
      });

      if (!seen.has(state.category)) {
        state.category = 'Tất cả';
      }

      dom.categoryFilters.innerHTML = '';
      categories.forEach((cat) => {
        const btn = document.createElement('button');
        const active = state.category === cat;
        btn.type = 'button';
        btn.className = `filter-chip${active ? ' is-active' : ''}`;
        btn.dataset.category = cat;
        btn.setAttribute('role', 'tab');
        btn.setAttribute('aria-selected', active ? 'true' : 'false');
        btn.textContent = cat;
        dom.categoryFilters.appendChild(btn);
      });
    }

    function renderVoucherChips() {
      const list = Object.values(config.vouchers || {});
      dom.voucherChips.innerHTML = '';
      list.forEach((v) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = `voucher-chip${v.memberOnly ? ' voucher-chip-member' : ''}`;
        btn.dataset.voucher = v.code;

        let shortRule = '';
        if (v.type === 'percent') {
          shortRule = ` (-${v.value}%)`;
        } else if (v.type === 'fixed') {
          shortRule = ` (-${Math.round(v.value / 1000)}k)`;
        }

        const seasonBadge =
          v.season && v.season !== 'Quanh năm'
            ? `<span class="voucher-chip-season">${escapeHTML(v.season)}</span>`
            : '';

        btn.innerHTML = `${escapeHTML(v.code)}${escapeHTML(shortRule)}${seasonBadge}`;
        btn.title = v.label || v.code;
        dom.voucherChips.appendChild(btn);
      });
    }

    function getUserInitial(name) {
      const clean = String(name || '').trim();
      return clean ? clean.charAt(0).toUpperCase() : 'M';
    }

    function getShortDisplayName(name) {
      const parts = String(name || '')
        .trim()
        .split(/\s+/)
        .filter(Boolean);
      if (parts.length === 0) return 'Tài khoản';
      if (parts.length === 1) return parts[0];
      return parts.slice(-2).join(' ');
    }

    function loadAuthState() {
      try {
        const rawUsers = localStorage.getItem(config.usersStorageKey || 'moc_studio_users_v1');
        if (rawUsers) {
          const parsedUsers = JSON.parse(rawUsers);
          if (Array.isArray(parsedUsers)) {
            state.users = parsedUsers.filter((u) => u && u.id && u.identifier);
          }
        }
      } catch (_err) {
        state.users = [];
      }

      try {
        const rawOrders = localStorage.getItem(config.ordersStorageKey || 'moc_studio_orders_v1');
        if (rawOrders) {
          const parsedOrders = JSON.parse(rawOrders);
          if (Array.isArray(parsedOrders)) {
            state.orders = parsedOrders.filter((o) => o && o.id);
          }
        }
      } catch (_err) {
        state.orders = [];
      }

      try {
        const rawSession = localStorage.getItem(config.sessionStorageKey || 'moc_studio_session_v1');
        if (rawSession) {
          const parsedSession = JSON.parse(rawSession);
          const sessionId = parsedSession && parsedSession.userId;
          if (sessionId && state.users.some((u) => u.id === sessionId)) {
            state.currentUserId = sessionId;
          }
        }
      } catch (_err) {
        state.currentUserId = null;
      }
    }

    function saveUsers() {
      try {
        localStorage.setItem(
          config.usersStorageKey || 'moc_studio_users_v1',
          JSON.stringify(state.users)
        );
      } catch (_err) {
        // Ignore storage errors cleanly
      }
    }

    function saveSession() {
      try {
        if (state.currentUserId) {
          localStorage.setItem(
            config.sessionStorageKey || 'moc_studio_session_v1',
            JSON.stringify({ userId: state.currentUserId })
          );
        } else {
          localStorage.removeItem(config.sessionStorageKey || 'moc_studio_session_v1');
        }
      } catch (_err) {
        // Ignore storage errors cleanly
      }
    }

    function saveOrders() {
      try {
        localStorage.setItem(
          config.ordersStorageKey || 'moc_studio_orders_v1',
          JSON.stringify(state.orders)
        );
      } catch (_err) {
        // Ignore storage errors cleanly
      }
    }

    function renderOrderHistory(user) {
      const userOrders = !user
        ? []
        : state.backendMode === 'php'
          ? state.orders
          : state.orders.filter((order) => order.userId === user.id);
      dom.accOrdersCount.textContent = String(userOrders.length);
      dom.accountOrdersList.innerHTML = '';

      if (userOrders.length === 0) {
        dom.accountOrdersEmpty.hidden = false;
        return;
      }

      dom.accountOrdersEmpty.hidden = true;
      const frag = document.createDocumentFragment();

      userOrders.forEach((order) => {
        const card = document.createElement('div');
        card.className = 'order-history-card';
        const itemsSummary = Array.isArray(order.items)
          ? order.items
              .map((item) => `${escapeHTML(item.name)} (${escapeHTML(item.variant)}) ×${item.qty}`)
              .join(', ')
          : '';
        const dateStr = order.createdAt
          ? new Date(order.createdAt).toLocaleString('vi-VN', {
              day: '2-digit',
              month: '2-digit',
              year: 'numeric',
              hour: '2-digit',
              minute: '2-digit',
            })
          : '';

        card.innerHTML = `
          <div class="order-history-top">
            <span class="order-history-code">${escapeHTML(order.id)}</span>
            <span class="order-history-status">Đã đặt</span>
          </div>
          <div class="order-history-meta">${escapeHTML(dateStr)} • ${escapeHTML(order.paymentLabel || 'COD')}</div>
          <p class="order-history-items">${itemsSummary}</p>
          <div class="order-history-bottom">
            <span>${Number(order.totalQty || 0)} sản phẩm</span>
            <strong>${formatVND(order.total || 0)}</strong>
          </div>
        `;
        frag.appendChild(card);
      });

      dom.accountOrdersList.appendChild(frag);
    }

    function renderAuthUI() {
      const user = getCurrentUser();
      dom.adminLink.hidden = !(user && user.role === 'admin');
      if (dom.authDisclaimer) {
        dom.authDisclaimer.textContent =
          state.backendMode === 'php'
            ? 'Tài khoản được bảo mật và lưu trên cơ sở dữ liệu MySQL (PHP).'
            : 'Tài khoản demo được lưu cục bộ trên trình duyệt của bạn.';
      }

      if (user) {
        dom.authIcon.hidden = true;
        dom.authAvatar.hidden = false;
        dom.authAvatar.textContent = getUserInitial(user.name);
        dom.authBtnLabel.textContent = getShortDisplayName(user.name);
        dom.authOpenBtn.setAttribute('aria-label', `Tài khoản của ${user.name}`);

        dom.memberBannerGuest.hidden = true;
        dom.memberBannerMember.hidden = false;
        dom.memberBannerName.textContent = user.name;
        dom.checkoutLoginHint.hidden = true;

        dom.authGuestView.hidden = true;
        dom.authAccountView.hidden = false;
        dom.accountAvatarLg.textContent = getUserInitial(user.name);
        dom.accountDisplayName.textContent = user.name;
        dom.accountIdentifierText.textContent = user.email || user.phone || user.identifier || '';
        dom.profileName.value = user.name || '';
        dom.profilePhone.value = user.phone || '';
        dom.profileAddress.value = user.address || '';
        renderOrderHistory(user);
      } else {
        dom.authIcon.hidden = false;
        dom.authAvatar.hidden = true;
        dom.authBtnLabel.textContent = 'Đăng nhập';
        dom.authOpenBtn.setAttribute('aria-label', 'Đăng nhập hoặc đăng ký thành viên');

        dom.memberBannerGuest.hidden = false;
        dom.memberBannerMember.hidden = true;
        dom.checkoutLoginHint.hidden = false;

        dom.authGuestView.hidden = false;
        dom.authAccountView.hidden = true;
        renderOrderHistory(null);
      }
    }

    function setAuthTab(tab) {
      state.authTab = tab === 'register' ? 'register' : 'login';
      const isLogin = state.authTab === 'login';
      dom.authTabLogin.classList.toggle('is-active', isLogin);
      dom.authTabLogin.setAttribute('aria-selected', isLogin ? 'true' : 'false');
      dom.authTabRegister.classList.toggle('is-active', !isLogin);
      dom.authTabRegister.setAttribute('aria-selected', !isLogin ? 'true' : 'false');
      dom.loginForm.hidden = !isLogin;
      dom.registerForm.hidden = isLogin;
      dom.loginError.hidden = true;
      dom.registerError.hidden = true;
    }

    function setAccountTab(tab) {
      state.accountTab = tab === 'orders' ? 'orders' : 'profile';
      const isProfile = state.accountTab === 'profile';
      dom.accTabProfile.classList.toggle('is-active', isProfile);
      dom.accTabProfile.setAttribute('aria-selected', isProfile ? 'true' : 'false');
      dom.accTabOrders.classList.toggle('is-active', !isProfile);
      dom.accTabOrders.setAttribute('aria-selected', !isProfile ? 'true' : 'false');
      dom.accountProfilePanel.hidden = !isProfile;
      dom.accountOrdersPanel.hidden = isProfile;
      dom.profileSavedMsg.hidden = true;
    }

    function openAuthModal(preferredTab) {
      const user = getCurrentUser();
      if (user) {
        setAccountTab(preferredTab === 'orders' ? 'orders' : 'profile');
      } else {
        setAuthTab(preferredTab === 'register' ? 'register' : 'login');
      }
      renderAuthUI();
      dom.authModal.hidden = false;
      dom.authOpenBtn.setAttribute('aria-expanded', 'true');
      syncBodyScrollLock();

      if (user) {
        dom.authCloseBtn.focus();
      } else if (state.authTab === 'register') {
        dom.regName.focus();
      } else {
        dom.loginIdentifier.focus();
      }
    }

    function closeAuthModal() {
      dom.authModal.hidden = true;
      dom.authOpenBtn.setAttribute('aria-expanded', 'false');
      state.returnToCheckout = false;
      syncBodyScrollLock();
    }

    function showToast(message, options) {
      const opts = options || {};
      const toast = document.createElement('div');
      toast.className = 'toast';

      const msgSpan = document.createElement('span');
      msgSpan.textContent = message;
      toast.appendChild(msgSpan);

      let timer = null;
      const dismiss = () => {
        if (timer) clearTimeout(timer);
        if (toast.parentNode) toast.remove();
      };

      if (opts.actionLabel && typeof opts.onAction === 'function') {
        const actionBtn = document.createElement('button');
        actionBtn.type = 'button';
        actionBtn.className = 'toast-action';
        actionBtn.textContent = opts.actionLabel;
        actionBtn.addEventListener('click', () => {
          opts.onAction();
          dismiss();
        });
        toast.appendChild(actionBtn);
      }

      while (dom.toastContainer.children.length >= 3) {
        dom.toastContainer.firstElementChild.remove();
      }
      dom.toastContainer.appendChild(toast);

      timer = setTimeout(dismiss, opts.duration || 3600);
    }

    function bounceCartBadge() {
      dom.cartBadge.classList.remove('is-bouncing');
      void dom.cartBadge.offsetWidth;
      dom.cartBadge.classList.add('is-bouncing');
    }

    function addToCart(productId, variant, qty) {
      const product = productsMap.get(productId);
      if (!product) return;

      const chosenVariant = product.variants.includes(variant) ? variant : product.variants[0];
      const addQty = Math.max(1, Math.floor(Number(qty) || 1));
      const key = makeCartKey(product.id, chosenVariant);

      const existing = state.cart.find((item) => item.key === key);
      if (existing) {
        existing.qty += addQty;
        existing.selected = true;
      } else {
        state.cart.push({
          key,
          productId: product.id,
          variant: chosenVariant,
          qty: addQty,
          selected: true,
        });
      }

      saveState();
      renderCart();
      bounceCartBadge();
      showToast(`Đã thêm "${product.name}" (${chosenVariant}) vào giỏ`, {
        actionLabel: 'Xem giỏ',
        onAction: openCartDrawer,
      });
    }

    function removeCartItemWithUndo(key) {
      const idx = state.cart.findIndex((item) => item.key === key);
      if (idx === -1) return;

      const [removed] = state.cart.splice(idx, 1);
      const prevVoucher = state.voucherCode;
      if (state.cart.length === 0) {
        state.voucherCode = '';
        state.voucherFeedback = null;
      }

      saveState();
      renderCart();

      const product = productsMap.get(removed.productId);
      const name = product ? product.name : 'sản phẩm';
      showToast(`Đã xóa "${name}" khỏi giỏ`, {
        actionLabel: 'Hoàn tác',
        duration: 4500,
        onAction: () => {
          const existing = state.cart.find((item) => item.key === removed.key);
          if (existing) {
            existing.qty += removed.qty;
          } else {
            const insertAt = Math.min(idx, state.cart.length);
            state.cart.splice(insertAt, 0, removed);
          }
          if (!state.voucherCode && prevVoucher) {
            state.voucherCode = prevVoucher;
          }
          saveState();
          renderCart();
        },
      });
    }

    function updateCartItemQty(key, delta) {
      const item = state.cart.find((entry) => entry.key === key);
      if (!item) return;

      const nextQty = item.qty + delta;
      if (nextQty <= 0) {
        removeCartItemWithUndo(key);
        return;
      }

      item.qty = nextQty;
      saveState();
      renderCart();
    }

    function renderProducts() {
      const filtered = filterAndSortProducts(products, {
        search: state.search,
        category: state.category,
        sortBy: state.sortBy,
      });

      dom.resultsCount.textContent = `Hiển thị ${filtered.length} sản phẩm`;
      dom.productGrid.innerHTML = '';

      if (filtered.length === 0) {
        dom.emptyState.hidden = false;
        return;
      }

      dom.emptyState.hidden = true;
      const fragment = document.createDocumentFragment();

      filtered.forEach((product) => {
        const discountPct = getDiscountPercent(product);
        const card = document.createElement('article');
        card.className = 'product-card';

        card.innerHTML = `
          <div class="card-media">
            <button type="button" class="card-image-btn" data-action="quick-view" data-id="${escapeHTML(product.id)}" aria-label="Xem nhanh ${escapeHTML(product.name)}">
              <img class="card-image" src="${escapeHTML(product.image)}" alt="${escapeHTML(product.name)}" loading="lazy" />
            </button>
            <div class="card-badges">
              ${product.tag ? `<span class="badge badge-tag">${escapeHTML(product.tag)}</span>` : ''}
              ${discountPct > 0 ? `<span class="badge badge-sale">-${discountPct}%</span>` : ''}
            </div>
            <button type="button" class="card-quickview-pill" data-action="quick-view" data-id="${escapeHTML(product.id)}">
              Xem nhanh
            </button>
          </div>
          <div class="card-body">
            <div class="card-top-meta">
              <span>${escapeHTML(product.category)}</span>
              <span class="card-rating">★ ${product.rating.toFixed(1)} (${product.sold})</span>
            </div>
            <button type="button" class="card-title-btn" data-action="quick-view" data-id="${escapeHTML(product.id)}">
              ${escapeHTML(product.name)}
            </button>
            <div class="card-variant-hint">${escapeHTML(product.variantLabel)}: ${escapeHTML(product.variants.join(', '))}</div>
            <div class="card-footer">
              <div class="price-row">
                <span class="price-current">${formatVND(product.price)}</span>
                ${product.originalPrice ? `<span class="price-original">${formatVND(product.originalPrice)}</span>` : ''}
              </div>
              <button type="button" class="btn btn-add-card" data-action="quick-add" data-id="${escapeHTML(product.id)}">
                + Thêm vào giỏ
              </button>
            </div>
          </div>
        `;

        const img = card.querySelector('.card-image');
        attachImageFallback(img, product.category);
        fragment.appendChild(card);
      });

      dom.productGrid.appendChild(fragment);
    }

    function renderCart() {
      const totals = calculateCartTotals(state.cart, productsMap, config, state.voucherCode, {
        isMember: Boolean(getCurrentUser()),
      });

      // Update header indicators
      dom.cartBadge.textContent = String(totals.totalCartQty);
      dom.headerCartTotal.textContent = formatVND(totals.finalTotal);
      dom.cartDrawerCount.textContent = `${totals.totalCartQty} sản phẩm`;

      const hasItems = totals.totalRows > 0;
      dom.cartClearBtn.hidden = !hasItems;
      dom.cartSelectBar.hidden = !hasItems;
      dom.cartEmpty.hidden = hasItems;
      dom.cartFooter.hidden = !hasItems;

      // Freeship progress bar
      if (!hasItems) {
        dom.freeshipBanner.classList.remove('is-unlocked');
        dom.freeshipText.textContent = `Mua thêm ${formatVND(config.freeshipThreshold)} để được miễn phí vận chuyển`;
        dom.freeshipBarFill.style.width = '0%';
        dom.freeshipTrack.setAttribute('aria-valuenow', '0');
      } else if (totals.selectedQty === 0) {
        dom.freeshipBanner.classList.remove('is-unlocked');
        dom.freeshipText.textContent = 'Chọn sản phẩm bên dưới để tính ưu đãi Freeship';
        dom.freeshipBarFill.style.width = '0%';
        dom.freeshipTrack.setAttribute('aria-valuenow', '0');
      } else if (totals.freeshipUnlocked) {
        dom.freeshipBanner.classList.add('is-unlocked');
        dom.freeshipText.textContent = 'Đơn hàng của bạn đã được Miễn phí vận chuyển!';
        dom.freeshipBarFill.style.width = '100%';
        dom.freeshipTrack.setAttribute('aria-valuenow', '100');
      } else {
        dom.freeshipBanner.classList.remove('is-unlocked');
        dom.freeshipText.innerHTML = `Mua thêm <strong>${formatVND(totals.freeshipRemaining)}</strong> để được miễn phí vận chuyển`;
        dom.freeshipBarFill.style.width = `${totals.freeshipProgress}%`;
        dom.freeshipTrack.setAttribute('aria-valuenow', String(totals.freeshipProgress));
      }

      // Select all checkbox state
      const allChecked = hasItems && totals.selectedRowsCount === totals.totalRows;
      dom.cartSelectAll.checked = allChecked;
      dom.cartSelectAll.indeterminate =
        hasItems && totals.selectedRowsCount > 0 && totals.selectedRowsCount < totals.totalRows;
      dom.cartSelectAllLabel.textContent = `Chọn tất cả (${totals.selectedRowsCount}/${totals.totalRows})`;

      // Cart items list
      dom.cartItems.innerHTML = '';
      if (hasItems) {
        const frag = document.createDocumentFragment();
        state.cart.forEach((item) => {
          const product = productsMap.get(item.productId);
          if (!product) return;

          const row = document.createElement('div');
          row.className = 'cart-item';
          row.dataset.key = item.key;
          const lineTotal = product.price * item.qty;

          row.innerHTML = `
            <div class="cart-item-check-wrap">
              <input
                type="checkbox"
                class="cart-item-checkbox"
                data-action="toggle-item"
                data-key="${escapeHTML(item.key)}"
                aria-label="Chọn ${escapeHTML(product.name)}"
                ${item.selected !== false ? 'checked' : ''}
              />
            </div>
            <img class="cart-item-img" src="${escapeHTML(product.image)}" alt="${escapeHTML(product.name)}" />
            <div class="cart-item-info">
              <div class="cart-item-head">
                <h3 class="cart-item-title">${escapeHTML(product.name)}</h3>
                <button
                  type="button"
                  class="cart-item-remove"
                  data-action="remove-item"
                  data-key="${escapeHTML(item.key)}"
                  aria-label="Xóa ${escapeHTML(product.name)}"
                >
                  Xóa
                </button>
              </div>
              <p class="cart-item-variant">${escapeHTML(product.variantLabel)}: ${escapeHTML(item.variant)}</p>
              <div class="cart-item-bottom">
                <div class="qty-stepper cart-item-stepper">
                  <button
                    type="button"
                    class="qty-btn"
                    data-action="dec-qty"
                    data-key="${escapeHTML(item.key)}"
                    aria-label="Giảm số lượng ${escapeHTML(product.name)}"
                  >−</button>
                  <span class="qty-value">${item.qty}</span>
                  <button
                    type="button"
                    class="qty-btn"
                    data-action="inc-qty"
                    data-key="${escapeHTML(item.key)}"
                    aria-label="Tăng số lượng ${escapeHTML(product.name)}"
                  >+</button>
                </div>
                <div class="cart-item-price-group">
                  <span class="cart-item-line-total">${formatVND(lineTotal)}</span>
                  <span class="cart-item-unit">${formatVND(product.price)}/sp</span>
                </div>
              </div>
            </div>
          `;

          attachImageFallback(row.querySelector('.cart-item-img'), product.category);
          frag.appendChild(row);
        });
        dom.cartItems.appendChild(frag);
      }

      // Voucher UI
      if (state.voucherCode) {
        dom.activeVoucherPill.hidden = false;
        const vInfo = config.vouchers && config.vouchers[state.voucherCode];
        dom.activeVoucherCode.textContent = vInfo
          ? `${vInfo.code} (${vInfo.label})`
          : state.voucherCode;
      } else {
        dom.activeVoucherPill.hidden = true;
      }

      if (state.voucherFeedback) {
        dom.voucherMessage.hidden = false;
        dom.voucherMessage.textContent = state.voucherFeedback.text;
        dom.voucherMessage.className = `voucher-message ${
          state.voucherFeedback.type === 'error' ? 'is-error' : 'is-success'
        }`;
      } else if (state.voucherCode && totals.voucherWarning) {
        dom.voucherMessage.hidden = false;
        dom.voucherMessage.textContent = totals.voucherWarning;
        dom.voucherMessage.className = 'voucher-message is-error';
      } else {
        dom.voucherMessage.hidden = true;
      }

      // Summary totals
      dom.summaryQty.textContent = `${totals.selectedQty} sản phẩm`;
      dom.summarySubtotal.textContent = formatVND(totals.subtotal);
      if (totals.discount > 0) {
        dom.summaryDiscountRow.hidden = false;
        dom.summaryDiscount.textContent = `-${formatVND(totals.discount)}`;
      } else {
        dom.summaryDiscountRow.hidden = true;
      }

      if (totals.selectedQty === 0) {
        dom.summaryShipping.textContent = formatVND(0);
      } else if (totals.shippingFee === 0) {
        dom.summaryShipping.textContent = 'Miễn phí';
      } else {
        dom.summaryShipping.textContent = formatVND(totals.shippingFee);
      }

      dom.summaryTotal.textContent = formatVND(totals.finalTotal);
      dom.checkoutOpenBtn.disabled = totals.selectedQty === 0;
    }

    // Drawer & Modal Controls
    function syncBodyScrollLock() {
      const anyOpen =
        dom.cartDrawer.classList.contains('is-open') ||
        !dom.quickViewModal.hidden ||
        !dom.checkoutModal.hidden ||
        !dom.authModal.hidden;
      document.body.style.overflow = anyOpen ? 'hidden' : '';
    }

    function openCartDrawer() {
      dom.drawerBackdrop.hidden = false;
      dom.cartDrawer.classList.add('is-open');
      dom.cartDrawer.setAttribute('aria-hidden', 'false');
      dom.cartOpenBtn.setAttribute('aria-expanded', 'true');
      syncBodyScrollLock();
    }

    function closeCartDrawer() {
      dom.drawerBackdrop.hidden = true;
      dom.cartDrawer.classList.remove('is-open');
      dom.cartDrawer.setAttribute('aria-hidden', 'true');
      dom.cartOpenBtn.setAttribute('aria-expanded', 'false');
      syncBodyScrollLock();
    }

    function openQuickView(productId) {
      const product = productsMap.get(productId);
      if (!product) return;

      state.quickViewProductId = product.id;
      state.quickViewVariant = product.variants[0];
      state.quickViewQty = 1;

      dom.qvImage.src = product.image;
      dom.qvImage.alt = product.name;
      delete dom.qvImage.dataset.fallbackApplied;
      attachImageFallback(dom.qvImage, product.category);

      if (product.tag) {
        dom.qvTag.textContent = product.tag;
        dom.qvTag.hidden = false;
      } else {
        dom.qvTag.hidden = true;
      }

      const discountPct = getDiscountPercent(product);
      if (discountPct > 0) {
        dom.qvDiscountBadge.textContent = `-${discountPct}%`;
        dom.qvDiscountBadge.hidden = false;
      } else {
        dom.qvDiscountBadge.hidden = true;
      }

      dom.qvCategory.textContent = product.category;
      dom.qvTitle.textContent = product.name;
      dom.qvRating.textContent = product.rating.toFixed(1);
      dom.qvSold.textContent = String(product.sold);
      dom.qvPrice.textContent = formatVND(product.price);

      if (product.originalPrice) {
        dom.qvOriginalPrice.textContent = formatVND(product.originalPrice);
        dom.qvOriginalPrice.hidden = false;
      } else {
        dom.qvOriginalPrice.hidden = true;
      }

      dom.qvDescription.textContent = product.description;
      dom.qvVariantLabel.textContent = `${product.variantLabel}: ${state.quickViewVariant}`;
      dom.qvQtyValue.textContent = '1';

      renderQuickViewVariants(product);

      dom.quickViewModal.hidden = false;
      syncBodyScrollLock();
      dom.qvCloseBtn.focus();
    }

    function renderQuickViewVariants(product) {
      dom.qvVariants.innerHTML = '';
      product.variants.forEach((variant) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = `variant-pill${variant === state.quickViewVariant ? ' is-selected' : ''}`;
        btn.textContent = variant;
        btn.addEventListener('click', () => {
          state.quickViewVariant = variant;
          dom.qvVariantLabel.textContent = `${product.variantLabel}: ${variant}`;
          renderQuickViewVariants(product);
        });
        dom.qvVariants.appendChild(btn);
      });
    }

    function closeQuickView() {
      dom.quickViewModal.hidden = true;
      state.quickViewProductId = null;
      syncBodyScrollLock();
    }

    function clearCheckoutErrors() {
      [
        [dom.customerName, dom.errorName],
        [dom.customerPhone, dom.errorPhone],
        [dom.customerAddress, dom.errorAddress],
      ].forEach(([input, errEl]) => {
        input.classList.remove('is-invalid');
        errEl.hidden = true;
        errEl.textContent = '';
      });
    }

    function openCheckoutModal() {
      const user = getCurrentUser();
      const totals = calculateCartTotals(state.cart, productsMap, config, state.voucherCode, {
        isMember: Boolean(user),
      });
      if (totals.selectedQty === 0) {
        showToast('Vui lòng chọn ít nhất 1 sản phẩm để đặt hàng.');
        return;
      }

      closeCartDrawer();
      clearCheckoutErrors();
      dom.checkoutFormView.hidden = false;
      dom.checkoutSuccess.hidden = true;
      dom.checkoutLoginHint.hidden = Boolean(user);

      if (user) {
        if (!dom.customerName.value.trim() && user.name) {
          dom.customerName.value = user.name;
        }
        if (!dom.customerPhone.value.trim() && user.phone) {
          dom.customerPhone.value = user.phone;
        }
        if (!dom.customerAddress.value.trim() && user.address) {
          dom.customerAddress.value = user.address;
        }
      }

      // Populate checkout summary items
      dom.checkoutItemsList.innerHTML = '';
      state.cart.forEach((item) => {
        if (item.selected === false) return;
        const product = productsMap.get(item.productId);
        if (!product) return;

        const row = document.createElement('div');
        row.className = 'checkout-item-row';
        row.innerHTML = `
          <img src="${escapeHTML(product.image)}" alt="${escapeHTML(product.name)}" />
          <div class="checkout-item-meta">
            <strong>${escapeHTML(product.name)}</strong>
            <span>${escapeHTML(item.variant)} × ${item.qty}</span>
          </div>
          <strong>${formatVND(product.price * item.qty)}</strong>
        `;
        attachImageFallback(row.querySelector('img'), product.category);
        dom.checkoutItemsList.appendChild(row);
      });

      dom.checkoutSummaryQty.textContent = `${totals.selectedQty} sản phẩm`;
      dom.checkoutSubtotal.textContent = formatVND(totals.subtotal);
      if (totals.discount > 0) {
        dom.checkoutDiscountRow.hidden = false;
        dom.checkoutDiscount.textContent = `-${formatVND(totals.discount)}`;
      } else {
        dom.checkoutDiscountRow.hidden = true;
      }
      dom.checkoutShipping.textContent =
        totals.shippingFee === 0 ? 'Miễn phí' : formatVND(totals.shippingFee);
      dom.checkoutTotal.textContent = formatVND(totals.finalTotal);

      dom.checkoutModal.hidden = false;
      syncBodyScrollLock();
      dom.customerName.focus();
    }

    function closeCheckoutModal() {
      dom.checkoutModal.hidden = true;
      syncBodyScrollLock();
    }

    function applyVoucherCode(rawCode) {
      const code = String(rawCode || '').trim().toUpperCase();
      if (!code) {
        state.voucherFeedback = { type: 'error', text: 'Vui lòng nhập mã giảm giá.' };
        renderCart();
        return;
      }

      const voucher = config.vouchers && config.vouchers[code];
      if (!voucher) {
        state.voucherFeedback = {
          type: 'error',
          text: `Mã "${code}" không hợp lệ. Thử: GIAM10, CHAO50 hoặc FREESHIP.`,
        };
        renderCart();
        return;
      }

      const previewTotals = calculateCartTotals(state.cart, productsMap, config, code, {
        isMember: Boolean(getCurrentUser()),
      });
      if (previewTotals.voucherWarning) {
        state.voucherFeedback = { type: 'error', text: previewTotals.voucherWarning };
        renderCart();
        if (voucher.memberOnly && !getCurrentUser()) {
          showToast('Đăng nhập thành viên để dùng mã MEMBER15.', {
            actionLabel: 'Đăng nhập',
            onAction: () => openAuthModal('login'),
          });
        }
        return;
      }

      state.voucherCode = code;
      state.voucherFeedback = { type: 'success', text: `Đã áp dụng mã ${voucher.code}: ${voucher.label}.` };
      dom.voucherInput.value = '';
      saveState();
      renderCart();
    }

    // Event Listeners
    dom.searchInput.addEventListener('input', (e) => {
      state.search = e.target.value;
      dom.searchClear.hidden = state.search.length === 0;
      renderProducts();
    });

    dom.searchClear.addEventListener('click', () => {
      state.search = '';
      dom.searchInput.value = '';
      dom.searchClear.hidden = true;
      renderProducts();
      dom.searchInput.focus();
    });

    dom.categoryFilters.addEventListener('click', (e) => {
      const btn = e.target.closest('.filter-chip');
      if (!btn) return;
      state.category = btn.dataset.category || 'Tất cả';

      dom.categoryFilters.querySelectorAll('.filter-chip').forEach((chip) => {
        const active = chip === btn;
        chip.classList.toggle('is-active', active);
        chip.setAttribute('aria-selected', active ? 'true' : 'false');
      });

      renderProducts();
    });

    dom.sortSelect.addEventListener('change', (e) => {
      state.sortBy = e.target.value;
      renderProducts();
    });

    dom.resetFiltersBtn.addEventListener('click', () => {
      state.search = '';
      state.category = 'Tất cả';
      state.sortBy = 'featured';
      dom.searchInput.value = '';
      dom.searchClear.hidden = true;
      dom.sortSelect.value = 'featured';

      dom.categoryFilters.querySelectorAll('.filter-chip').forEach((chip) => {
        const active = chip.dataset.category === 'Tất cả';
        chip.classList.toggle('is-active', active);
        chip.setAttribute('aria-selected', active ? 'true' : 'false');
      });

      renderProducts();
    });

    dom.productGrid.addEventListener('click', (e) => {
      const target = e.target.closest('[data-action]');
      if (!target) return;

      const action = target.dataset.action;
      const productId = target.dataset.id;
      if (!productId) return;

      if (action === 'quick-view') {
        openQuickView(productId);
      } else if (action === 'quick-add') {
        const product = productsMap.get(productId);
        if (!product) return;
        addToCart(productId, product.variants[0], 1);

        target.classList.add('is-added');
        target.textContent = '✓ Đã thêm';
        clearTimeout(target._addedTimer);
        target._addedTimer = setTimeout(() => {
          target.classList.remove('is-added');
          target.textContent = '+ Thêm vào giỏ';
        }, 900);
      }
    });

    // Quick View listeners
    dom.qvCloseBtn.addEventListener('click', closeQuickView);
    dom.quickViewModal.addEventListener('click', (e) => {
      if (e.target === dom.quickViewModal) closeQuickView();
    });

    dom.qvQtyDec.addEventListener('click', () => {
      state.quickViewQty = Math.max(1, state.quickViewQty - 1);
      dom.qvQtyValue.textContent = String(state.quickViewQty);
    });

    dom.qvQtyInc.addEventListener('click', () => {
      state.quickViewQty = Math.min(99, state.quickViewQty + 1);
      dom.qvQtyValue.textContent = String(state.quickViewQty);
    });

    dom.qvAddBtn.addEventListener('click', () => {
      if (!state.quickViewProductId) return;
      addToCart(state.quickViewProductId, state.quickViewVariant, state.quickViewQty);
      closeQuickView();
    });

    // Cart Drawer listeners
    dom.cartOpenBtn.addEventListener('click', openCartDrawer);
    dom.cartCloseBtn.addEventListener('click', closeCartDrawer);
    dom.drawerBackdrop.addEventListener('click', closeCartDrawer);
    dom.cartEmptyShopBtn.addEventListener('click', closeCartDrawer);

    dom.cartSelectAll.addEventListener('change', (e) => {
      const checked = e.target.checked;
      state.cart.forEach((item) => {
        item.selected = checked;
      });
      saveState();
      renderCart();
    });

    dom.cartClearBtn.addEventListener('click', () => {
      if (state.cart.length === 0) return;
      const snapshotCart = state.cart.map((item) => ({ ...item }));
      const snapshotVoucher = state.voucherCode;

      state.cart = [];
      state.voucherCode = '';
      state.voucherFeedback = null;
      saveState();
      renderCart();

      showToast('Đã xóa toàn bộ giỏ hàng', {
        actionLabel: 'Hoàn tác',
        duration: 4500,
        onAction: () => {
          state.cart = snapshotCart;
          state.voucherCode = snapshotVoucher;
          saveState();
          renderCart();
        },
      });
    });

    dom.cartItems.addEventListener('click', (e) => {
      const btn = e.target.closest('button[data-action]');
      if (!btn) return;
      const action = btn.dataset.action;
      const key = btn.dataset.key;
      if (!key) return;

      if (action === 'inc-qty') {
        updateCartItemQty(key, 1);
      } else if (action === 'dec-qty') {
        updateCartItemQty(key, -1);
      } else if (action === 'remove-item') {
        removeCartItemWithUndo(key);
      }
    });

    dom.cartItems.addEventListener('change', (e) => {
      const checkbox = e.target.closest('input[data-action="toggle-item"]');
      if (!checkbox) return;
      const key = checkbox.dataset.key;
      const item = state.cart.find((entry) => entry.key === key);
      if (!item) return;

      item.selected = checkbox.checked;
      saveState();
      renderCart();
    });

    dom.voucherForm.addEventListener('submit', (e) => {
      e.preventDefault();
      applyVoucherCode(dom.voucherInput.value);
    });

    dom.voucherChips.addEventListener('click', (e) => {
      const chip = e.target.closest('.voucher-chip');
      if (!chip) return;
      const code = chip.dataset.voucher;
      if (code) {
        dom.voucherInput.value = code;
        applyVoucherCode(code);
      }
    });

    dom.voucherRemoveBtn.addEventListener('click', () => {
      state.voucherCode = '';
      state.voucherFeedback = null;
      saveState();
      renderCart();
    });

    // Checkout listeners
    dom.checkoutOpenBtn.addEventListener('click', openCheckoutModal);
    dom.checkoutCloseBtn.addEventListener('click', closeCheckoutModal);
    dom.orderContinueBtn.addEventListener('click', closeCheckoutModal);
    dom.checkoutModal.addEventListener('click', (e) => {
      if (e.target === dom.checkoutModal) closeCheckoutModal();
    });

    dom.checkoutForm.addEventListener('change', (e) => {
      if (e.target.name === 'paymentMethod') {
        dom.bankTransferNote.hidden = e.target.value !== 'bank';
      }
    });

    dom.checkoutForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      clearCheckoutErrors();

      const name = dom.customerName.value.trim();
      const rawPhone = dom.customerPhone.value.trim();
      const normalizedPhone = rawPhone.replace(/[\s.-]/g, '');
      const address = dom.customerAddress.value.trim();
      const note = dom.customerNote.value.trim();

      let valid = true;
      if (name.length < 2) {
        dom.customerName.classList.add('is-invalid');
        dom.errorName.textContent = 'Vui lòng nhập họ tên người nhận.';
        dom.errorName.hidden = false;
        valid = false;
      }

      if (!/^\d{9,11}$/.test(normalizedPhone)) {
        dom.customerPhone.classList.add('is-invalid');
        dom.errorPhone.textContent = 'Số điện thoại không hợp lệ (cần 9–11 chữ số).';
        dom.errorPhone.hidden = false;
        valid = false;
      }

      if (address.length < 5) {
        dom.customerAddress.classList.add('is-invalid');
        dom.errorAddress.textContent = 'Vui lòng nhập địa chỉ nhận hàng cụ thể.';
        dom.errorAddress.hidden = false;
        valid = false;
      }

      if (!valid) return;

      const currentUser = getCurrentUser();
      const totals = calculateCartTotals(state.cart, productsMap, config, state.voucherCode, {
        isMember: Boolean(currentUser),
      });
      if (totals.selectedQty === 0) {
        closeCheckoutModal();
        showToast('Giỏ hàng không có sản phẩm nào được chọn.');
        return;
      }

      const paymentInput = dom.checkoutForm.querySelector('input[name="paymentMethod"]:checked');
      const paymentMethod = paymentInput ? paymentInput.value : 'cod';
      let paymentLabel =
        paymentMethod === 'bank' ? 'Chuyển khoản QR' : 'Thanh toán khi nhận hàng (COD)';
      let orderId = `#MC-${Math.floor(100000 + Math.random() * 900000)}`;
      let paidTotal = totals.finalTotal;

      const orderedItems = [];
      state.cart.forEach((item) => {
        if (item.selected === false) return;
        const product = productsMap.get(item.productId);
        if (!product) return;
        orderedItems.push({
          productId: product.id,
          name: product.name,
          variant: item.variant,
          qty: item.qty,
          price: product.price,
        });
      });

      if (state.backendMode === 'php') {
        dom.checkoutSubmitBtn.disabled = true;
        dom.checkoutSubmitBtn.textContent = 'Đang xử lý đơn hàng...';
        try {
          const data = await apiPost('api/orders.php', {
            customerName: name,
            customerPhone: normalizedPhone,
            customerAddress: address,
            customerNote: note,
            paymentMethod,
            voucherCode: totals.appliedVoucher ? totals.appliedVoucher.code : '',
            items: orderedItems.map((it) => ({
              productId: it.productId,
              variant: it.variant,
              qty: it.qty,
            })),
          });
          orderId = data.order.id;
          paymentLabel = data.order.paymentLabel || paymentLabel;
          paidTotal = Number(data.order.total ?? paidTotal);
          if (currentUser && Array.isArray(data.orders)) {
            state.orders = data.orders;
            if (!currentUser.phone) currentUser.phone = normalizedPhone;
            if (!currentUser.address) currentUser.address = address;
            renderAuthUI();
          }
        } catch (err) {
          showToast(err.message || 'Không thể đặt hàng lúc này.');
          return;
        } finally {
          dom.checkoutSubmitBtn.disabled = false;
          dom.checkoutSubmitBtn.textContent = 'Xác nhận đặt hàng';
        }
      } else if (currentUser) {
        state.orders.unshift({
          id: orderId,
          userId: currentUser.id,
          createdAt: new Date().toISOString(),
          items: orderedItems,
          totalQty: totals.selectedQty,
          subtotal: totals.subtotal,
          discount: totals.discount,
          shippingFee: totals.shippingFee,
          total: totals.finalTotal,
          paymentLabel,
          customerName: name,
          customerPhone: normalizedPhone,
          customerAddress: address,
          voucherCode: totals.appliedVoucher ? totals.appliedVoucher.code : '',
        });
        saveOrders();

        let profileUpdated = false;
        if (!currentUser.phone) {
          currentUser.phone = normalizedPhone;
          profileUpdated = true;
        }
        if (!currentUser.address) {
          currentUser.address = address;
          profileUpdated = true;
        }
        if (profileUpdated) saveUsers();
        renderAuthUI();
      }

      dom.orderCode.textContent = orderId;
      dom.orderCustomerName.textContent = name;
      dom.orderCustomerPhone.textContent = normalizedPhone;
      dom.orderCustomerAddress.textContent = address;
      dom.orderPaymentLabel.textContent = paymentLabel;
      dom.orderTotalPaid.textContent = formatVND(paidTotal);

      // Remove only checked/ordered items, preserving unchecked items
      state.cart = state.cart.filter((item) => item.selected === false);
      if (state.cart.length === 0) {
        state.voucherCode = '';
        state.voucherFeedback = null;
      }
      saveState();
      renderCart();

      dom.checkoutForm.reset();
      dom.bankTransferNote.hidden = true;
      dom.checkoutFormView.hidden = true;
      dom.checkoutSuccess.hidden = false;
    });

    // Auth, Member Banner & Account listeners
    dom.authOpenBtn.addEventListener('click', () => openAuthModal('login'));
    dom.authCloseBtn.addEventListener('click', closeAuthModal);
    dom.authModal.addEventListener('click', (e) => {
      if (e.target === dom.authModal) closeAuthModal();
    });

    dom.authTabLogin.addEventListener('click', () => setAuthTab('login'));
    dom.authTabRegister.addEventListener('click', () => setAuthTab('register'));
    dom.accTabProfile.addEventListener('click', () => setAccountTab('profile'));
    dom.accTabOrders.addEventListener('click', () => setAccountTab('orders'));

    dom.bannerRegisterBtn.addEventListener('click', () => openAuthModal('register'));
    dom.bannerLoginBtn.addEventListener('click', () => openAuthModal('login'));
    dom.bannerAccountBtn.addEventListener('click', () => openAuthModal('orders'));

    function handleApplyMemberVoucherAction() {
      if (state.cart.length > 0) {
        applyVoucherCode('MEMBER15');
        openCartDrawer();
      } else {
        showToast('Hãy thêm sản phẩm vào giỏ rồi chọn mã MEMBER15 nhé!');
      }
    }

    dom.bannerApplyMemberVoucher.addEventListener('click', handleApplyMemberVoucherAction);
    dom.accountApplyVoucherBtn.addEventListener('click', () => {
      closeAuthModal();
      handleApplyMemberVoucherAction();
    });

    dom.checkoutLoginBtn.addEventListener('click', () => {
      state.returnToCheckout = true;
      dom.checkoutModal.hidden = true;
      openAuthModal('login');
    });

    dom.loginForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      dom.loginError.hidden = true;
      const identifier = normalizeIdentifier(dom.loginIdentifier.value);
      const password = dom.loginPassword.value;

      if (!identifier || !password) {
        dom.loginError.textContent = 'Vui lòng nhập đầy đủ SĐT/Email và mật khẩu.';
        dom.loginError.hidden = false;
        return;
      }

      const shouldResumeCheckout = state.returnToCheckout;
      let loggedUser = null;

      if (state.backendMode === 'php') {
        try {
          const data = await apiPost('api/auth.php', {
            action: 'login',
            identifier,
            password,
          });
          state.phpUser = data.user;
          state.orders = Array.isArray(data.orders) ? data.orders : [];
          loggedUser = data.user;
        } catch (err) {
          dom.loginError.textContent = err.message;
          dom.loginError.hidden = false;
          return;
        }
      } else {
        const matched = state.users.find(
          (u) => u.identifier === identifier && u.password === password
        );
        if (!matched) {
          dom.loginError.textContent = 'Thông tin đăng nhập chưa đúng hoặc tài khoản chưa tồn tại.';
          dom.loginError.hidden = false;
          return;
        }
        state.currentUserId = matched.id;
        saveSession();
        loggedUser = matched;
      }

      dom.loginForm.reset();
      renderAuthUI();
      renderCart();
      closeAuthModal();

      if (shouldResumeCheckout) {
        openCheckoutModal();
      } else {
        showToast(`Đăng nhập thành công! Xin chào ${loggedUser.name}.`);
      }
    });

    dom.registerForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      dom.registerError.hidden = true;

      const check = validateRegistration({
        name: dom.regName.value,
        identifier: dom.regIdentifier.value,
        password: dom.regPassword.value,
      });

      if (!check.valid) {
        dom.registerError.textContent = check.error;
        dom.registerError.hidden = false;
        return;
      }

      const shouldResumeCheckout = state.returnToCheckout;
      const addressVal = dom.regAddress.value.trim();

      if (state.backendMode === 'php') {
        try {
          const data = await apiPost('api/auth.php', {
            action: 'register',
            name: check.name,
            identifier: check.normalizedIdentifier,
            password: dom.regPassword.value,
            address: addressVal,
          });
          state.phpUser = data.user;
          state.orders = Array.isArray(data.orders) ? data.orders : [];
        } catch (err) {
          dom.registerError.textContent = err.message;
          dom.registerError.hidden = false;
          return;
        }
      } else {
        if (state.users.some((u) => u.identifier === check.normalizedIdentifier)) {
          dom.registerError.textContent = 'SĐT hoặc Email này đã được đăng ký trước đó.';
          dom.registerError.hidden = false;
          return;
        }

        const newUser = {
          id: `usr_${Date.now()}`,
          name: check.name,
          identifier: check.normalizedIdentifier,
          phone: check.phone,
          email: check.email,
          address: addressVal,
          password: dom.regPassword.value,
          createdAt: new Date().toISOString(),
        };

        state.users.push(newUser);
        state.currentUserId = newUser.id;
        saveUsers();
        saveSession();
      }

      dom.registerForm.reset();
      renderAuthUI();
      renderCart();
      closeAuthModal();

      if (shouldResumeCheckout) {
        openCheckoutModal();
      } else {
        showToast('Đăng ký thành công! Bạn đã nhận mã MEMBER15 (-15%).', {
          actionLabel: 'Dùng MEMBER15',
          duration: 4500,
          onAction: handleApplyMemberVoucherAction,
        });
      }
    });

    dom.profileForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const user = getCurrentUser();
      if (!user) return;

      const nextName = dom.profileName.value.trim();
      const nextPhone = dom.profilePhone.value.trim().replace(/[\s.-]+/g, '');
      const nextAddress = dom.profileAddress.value.trim();

      if (nextName.length < 2) {
        showToast('Họ tên cần tối thiểu 2 ký tự.');
        return;
      }
      if (nextPhone && !isValidPhone(nextPhone)) {
        showToast('Số điện thoại mặc định cần có 9–11 chữ số.');
        return;
      }

      if (state.backendMode === 'php') {
        try {
          const data = await apiPost('api/auth.php', {
            action: 'profile',
            name: nextName,
            phone: nextPhone,
            address: nextAddress,
          });
          state.phpUser = data.user;
        } catch (err) {
          showToast(err.message);
          return;
        }
      } else {
        user.name = nextName;
        user.phone = nextPhone;
        user.address = nextAddress;
        saveUsers();
      }

      renderAuthUI();
      dom.profileSavedMsg.hidden = false;
    });

    dom.logoutBtn.addEventListener('click', async () => {
      if (state.backendMode === 'php') {
        try {
          await apiPost('api/auth.php', { action: 'logout' });
        } catch (_err) {
          // Clear client session state even if network error occurs
        }
        state.phpUser = null;
        state.orders = [];
      } else {
        state.currentUserId = null;
        saveSession();
      }

      const activeVoucher =
        state.voucherCode && config.vouchers ? config.vouchers[state.voucherCode] : null;
      if (activeVoucher && activeVoucher.memberOnly) {
        state.voucherCode = '';
        state.voucherFeedback = null;
        saveState();
      }

      renderAuthUI();
      renderCart();
      closeAuthModal();
      showToast('Đã đăng xuất tài khoản.');
    });

    async function initBackend() {
      try {
        const res = await fetch('api/bootstrap.php', {
          credentials: 'same-origin',
          cache: 'no-store',
        });
        const contentType = res.headers.get('content-type') || '';
        if (!contentType.includes('application/json')) {
          return;
        }
        const data = await res.json();
        if (res.status === 503 && data && data.needsSetup) {
          dom.setupNotice.hidden = false;
          return;
        }
        if (!res.ok || !data || !data.ok || data.mode !== 'php') {
          return;
        }

        state.backendMode = 'php';
        state.phpUser = data.user || null;
        state.orders = Array.isArray(data.orders) ? data.orders : [];
        syncCatalogData(data.products, data.config);

        const prevLen = state.cart.length;
        state.cart = state.cart.filter((item) => productsMap.has(item.productId));
        if (state.cart.length !== prevLen) {
          saveState();
        }
        if (state.voucherCode && !(config.vouchers && config.vouchers[state.voucherCode])) {
          state.voucherCode = '';
          saveState();
        }

        renderCategoryFilters();
        renderVoucherChips();
        renderProducts();
        renderAuthUI();
        renderCart();
      } catch (_err) {
        // Static server / offline fallback keeps local mode seamlessly
      }
    }

    // Global Escape key handler
    document.addEventListener('keydown', (e) => {
      if (e.key !== 'Escape') return;
      if (!dom.authModal.hidden) {
        closeAuthModal();
      } else if (!dom.checkoutModal.hidden) {
        closeCheckoutModal();
      } else if (!dom.quickViewModal.hidden) {
        closeQuickView();
      } else if (dom.cartDrawer.classList.contains('is-open')) {
        closeCartDrawer();
      }
    });

    // Initial load & render
    loadState();
    loadAuthState();
    renderCategoryFilters();
    renderVoucherChips();
    renderProducts();
    renderAuthUI();
    renderCart();
    initBackend();
  });
})(typeof window !== 'undefined' ? window : globalThis);
