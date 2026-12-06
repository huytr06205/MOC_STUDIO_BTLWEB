(function (root) {
  'use strict';

  const SHOP_CONFIG = {
    brandName: 'MỘC STUDIO',
    freeshipThreshold: 500000,
    defaultShippingFee: 30000,
    storageKey: 'moc_studio_cart_v1',
    usersStorageKey: 'moc_studio_users_v1',
    sessionStorageKey: 'moc_studio_session_v1',
    ordersStorageKey: 'moc_studio_orders_v1',
    vouchers: {
      GIAM10: {
        code: 'GIAM10',
        label: 'Giảm 10% (tối đa 100k)',
        type: 'percent',
        value: 10,
        maxDiscount: 100000,
        minSubtotal: 0,
      },
      MEMBER15: {
        code: 'MEMBER15',
        label: 'Giảm 15% thành viên (tối đa 150k)',
        type: 'percent',
        value: 15,
        maxDiscount: 150000,
        minSubtotal: 0,
        memberOnly: true,
      },
      CHAO50: {
        code: 'CHAO50',
        label: 'Giảm 50k cho đơn từ 300k',
        type: 'fixed',
        value: 50000,
        minSubtotal: 300000,
      },
      FREESHIP: {
        code: 'FREESHIP',
        label: 'Miễn phí vận chuyển',
        type: 'freeship',
        value: 0,
        minSubtotal: 0,
      },
    },
  };

  const SHOP_PRODUCTS = [
    {
      id: 'ao-thun-cotton-kem',
      name: 'Áo Thun Cotton Heavyweight',
      category: 'Áo',
      price: 249000,
      originalPrice: 299000,
      tag: 'Bán chạy',
      rating: 4.9,
      sold: 328,
      variantLabel: 'Kích thước',
      variants: ['S', 'M', 'L', 'XL'],
      image: 'assets/images/ao-thun.png',
      description:
        'Chất liệu cotton 250gsm dày dặn, thoáng mát và giữ form chuẩn sau nhiều lần giặt. Phom dáng suông dễ phối cùng quần jeans, kaki hoặc mặc layer hằng ngày.',
    },
    {
      id: 'ao-so-mi-linen-trang',
      name: 'Áo Sơ Mi Linen Tay Dài',
      category: 'Áo',
      price: 389000,
      originalPrice: null,
      tag: 'Mới',
      rating: 4.8,
      sold: 142,
      variantLabel: 'Kích thước',
      variants: ['S', 'M', 'L'],
      image: 'assets/images/ao-so-mi.png',
      description:
        'Vải linen pha cotton mềm nhẹ, hạn chế nhăn và thấm hút mồ hôi tốt cho khí hậu nhiệt đới. Thiết kế cổ đứng tối giản phù hợp cả đi làm lẫn dạo phố.',
    },
    {
      id: 'ao-khoac-kaki',
      name: 'Áo Khoác Kaki Form Rộng',
      category: 'Áo',
      price: 549000,
      originalPrice: 650000,
      tag: 'Giảm sâu',
      rating: 4.9,
      sold: 96,
      variantLabel: 'Kích thước',
      variants: ['M', 'L', 'XL'],
      image: 'assets/images/ao-khoac.png',
      description:
        'Kaki dệt chéo bền chắc màu cát ấm, có hai túi hộp trước tiện dụng và đường may hai kim sắc nét. Dễ dàng khoác ngoài áo thun cho những ngày se lạnh hoặc tránh nắng.',
    },
    {
      id: 'tui-tote-canvas',
      name: 'Túi Tote Canvas Đeo Vai',
      category: 'Túi',
      price: 179000,
      originalPrice: null,
      tag: 'Bán chạy',
      rating: 4.8,
      sold: 512,
      variantLabel: 'Màu sắc',
      variants: ['Kem', 'Đen', 'Xanh rêu'],
      image: 'assets/images/tui-tote.png',
      description:
        'Vải bố canvas 14oz đứng dáng, vừa vặn laptop 14 inch, sổ tay và bình nước cá nhân. Bên trong có ngăn nhỏ khóa kéo giúp cất gọn chìa khóa và thẻ xe.',
    },
    {
      id: 'balo-toi-gian',
      name: 'Balo Laptop Tối Giản 15"',
      category: 'Túi',
      price: 490000,
      originalPrice: 560000,
      tag: null,
      rating: 4.9,
      sold: 215,
      variantLabel: 'Màu sắc',
      variants: ['Đen nhám', 'Xám ghi'],
      image: 'assets/images/balo.png',
      description:
        'Thiết kế gọn gàng với chất liệu vải trượt nước nhẹ, ngăn chống sốc riêng cho laptop 15 inch và quai đeo đệm êm giảm áp lực vai khi di chuyển cả ngày.',
    },
    {
      id: 'mu-luoi-trai',
      name: 'Mũ Lưỡi Trai Cotton Washed',
      category: 'Phụ kiện',
      price: 149000,
      originalPrice: null,
      tag: null,
      rating: 4.7,
      sold: 284,
      variantLabel: 'Màu sắc',
      variants: ['Be', 'Đen', 'Navy'],
      image: 'assets/images/mu-luoi-trai.png',
      description:
        'Bề mặt cotton wash mềm mại tự nhiên, vành cong nhẹ tôn dáng khuôn mặt. Khóa gài kim loại phía sau giúp điều chỉnh kích cỡ linh hoạt cho nhiều vòng đầu.',
    },
    {
      id: 'kinh-mat-acetate',
      name: 'Kính Mát Gọng Acetate Cổ Điển',
      category: 'Phụ kiện',
      price: 279000,
      originalPrice: null,
      tag: 'Mới',
      rating: 4.8,
      sold: 119,
      variantLabel: 'Màu sắc',
      variants: ['Đen bóng', 'Đồi mồi'],
      image: 'assets/images/kinh-mat.svg',
      description:
        'Gọng acetate đúc nhẹ tay và bền màu, tròng kính chống tia UV400 bảo vệ mắt hiệu quả khi lái xe hoặc hoạt động ngoài trời. Kèm hộp đựng và khăn lau microfiber.',
    },
    {
      id: 'giay-sneaker-canvas',
      name: 'Giày Sneaker Canvas Low-Top',
      category: 'Giày dép',
      price: 590000,
      originalPrice: 690000,
      tag: 'Bán chạy',
      rating: 4.9,
      sold: 407,
      variantLabel: 'Size giày',
      variants: ['39', '40', '41', '42'],
      image: 'assets/images/giay-sneaker.png',
      description:
        'Thân giày canvas thoáng khí kết hợp đế cao su lưu hóa êm chân và bám đường tốt. Tông trắng ngà cổ điển dễ phối cùng mọi trang phục thường nhật.',
    },
  ];

  root.SHOP_CONFIG = SHOP_CONFIG;
  root.SHOP_PRODUCTS = SHOP_PRODUCTS;

  if (typeof module !== 'undefined' && module.exports) {
    module.exports = { SHOP_CONFIG, SHOP_PRODUCTS };
  }
})(typeof window !== 'undefined' ? window : globalThis);
