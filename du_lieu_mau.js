/* =====================================================================
 * DỮ LIỆU MẪU & CẤU HÌNH CỬA HÀNG — MỘC STUDIO
 * Dùng khi mở trực tiếp trang_chu.html không qua PHP/MySQL.
 * ===================================================================== */
(function(root) {
    'use strict';

    // Cấu hình chung của cửa hàng (tên thương hiệu, freeship, khóa lưu localStorage, mã giảm giá)
    const SHOP_CONFIG = {
        brandName: 'MỘC STUDIO',
        freeshipThreshold: 500000, // Đơn từ 500k được miễn phí ship
        defaultShippingFee: 30000, // Phí ship mặc định khi chưa đủ freeship
        storageKey: 'moc_studio_cart_v1',
        usersStorageKey: 'moc_studio_users_v1',
        sessionStorageKey: 'moc_studio_session_v1',
        ordersStorageKey: 'moc_studio_orders_v1',
        themeStorageKey: 'moc_studio_theme_v1', // Khóa lưu chế độ Sáng / Tối

        // Địa chỉ cửa hàng dùng cho nút "Chỉ đường" (mở tab mới sang Google Maps)
        storeLocation: {
            name: 'MỘC STUDIO — Cửa hàng chính',
            address: '153 trần đại nghĩa,hà nội',
            lat: 21.028511,
            lng: 105.804817,
        },

        // Danh sách mã giảm giá (voucher) hợp lệ
        vouchers: {
            GIAM10: { code: 'GIAM10', label: 'Giảm 10% (tối đa 100k)', type: 'percent', value: 10, maxDiscount: 100000, minSubtotal: 0 },
            MEMBER15: { code: 'MEMBER15', label: 'Giảm 15% thành viên (tối đa 150k)', type: 'percent', value: 15, maxDiscount: 150000, minSubtotal: 0, memberOnly: true },
            CHAO50: { code: 'CHAO50', label: 'Giảm 50k cho đơn từ 300k', type: 'fixed', value: 50000, minSubtotal: 300000 },
            FREESHIP: { code: 'FREESHIP', label: 'Miễn phí vận chuyển', type: 'freeship', value: 0, minSubtotal: 0 },
        },
    };

    // Danh sách sản phẩm mẫu (viết gọn dạng bảng, sau đó chuyển thành mảng object dễ dùng)
    const RAW_PRODUCTS = [
        ['ao-thun-cotton-kem', 'Áo Thun Cotton Heavyweight', 'Áo', 249000, 299000, 'Bán chạy', 4.9, 328, 'Kích thước', ['S', 'M', 'L', 'XL'], 'ao-thun.png',
            'Chất liệu cotton 250gsm dày dặn, thoáng mát và giữ form chuẩn sau nhiều lần giặt. Phom dáng suông dễ phối cùng quần jeans, kaki hoặc mặc layer hằng ngày.'
        ],
        ['ao-so-mi-linen-trang', 'Áo Sơ Mi Linen Tay Dài', 'Áo', 389000, null, 'Mới', 4.8, 142, 'Kích thước', ['S', 'M', 'L'], 'ao-so-mi.png',
            'Vải linen pha cotton mềm nhẹ, hạn chế nhăn và thấm hút mồ hôi tốt cho khí hậu nhiệt đới. Thiết kế cổ đứng tối giản phù hợp cả đi làm lẫn dạo phố.'
        ],
        ['ao-khoac-kaki', 'Áo Khoác Kaki Form Rộng', 'Áo', 549000, 650000, 'Giảm sâu', 4.9, 96, 'Kích thước', ['M', 'L', 'XL'], 'ao-khoac.png',
            'Kaki dệt chéo bền chắc màu cát ấm, có hai túi hộp trước tiện dụng và đường may hai kim sắc nét. Dễ dàng khoác ngoài áo thun cho những ngày se lạnh hoặc tránh nắng.'
        ],
        ['tui-tote-canvas', 'Túi Tote Canvas Đeo Vai', 'Túi', 179000, null, 'Bán chạy', 4.8, 512, 'Màu sắc', ['Kem', 'Đen', 'Xanh rêu'], 'tui-tote.png',
            'Vải bố canvas 14oz đứng dáng, vừa vặn laptop 14 inch, sổ tay và bình nước cá nhân. Bên trong có ngăn nhỏ khóa kéo giúp cất gọn chìa khóa và thẻ xe.'
        ],
        ['balo-toi-gian', 'Balo Laptop Tối Giản 15"', 'Túi', 490000, 560000, null, 4.9, 215, 'Màu sắc', ['Đen nhám', 'Xám ghi'], 'balo.png',
            'Thiết kế gọn gàng với chất liệu vải trượt nước nhẹ, ngăn chống sốc riêng cho laptop 15 inch và quai đeo đệm êm giảm áp lực vai khi di chuyển cả ngày.'
        ],
        ['mu-luoi-trai', 'Mũ Lưỡi Trai Cotton Washed', 'Phụ kiện', 149000, null, null, 4.7, 284, 'Màu sắc', ['Be', 'Đen', 'Navy'], 'mu-luoi-trai.png',
            'Bề mặt cotton wash mềm mại tự nhiên, vành cong nhẹ tôn dáng khuôn mặt. Khóa gài kim loại phía sau giúp điều chỉnh kích cỡ linh hoạt cho nhiều vòng đầu.'
        ],
        ['kinh-mat-acetate', 'Kính Mát Gọng Acetate Cổ Điển', 'Phụ kiện', 279000, null, 'Mới', 4.8, 119, 'Màu sắc', ['Đen bóng', 'Đồi mồi'], 'kinh-mat.svg',
            'Gọng acetate đúc nhẹ tay và bền màu, tròng kính chống tia UV400 bảo vệ mắt hiệu quả khi lái xe hoặc hoạt động ngoài trời. Kèm hộp đựng và khăn lau microfiber.'
        ],
        ['giay-sneaker-canvas', 'Giày Sneaker Canvas Low-Top', 'Giày dép', 590000, 690000, 'Bán chạy', 4.9, 407, 'Size giày', ['39', '40', '41', '42'], 'giay-sneaker.png',
            'Thân giày canvas thoáng khí kết hợp đế cao su lưu hóa êm chân và bám đường tốt. Tông trắng ngà cổ điển dễ phối cùng mọi trang phục thường nhật.'
        ],
    ];

    // Chuyển từng dòng trong RAW_PRODUCTS thành object sản phẩm hoàn chỉnh
    const SHOP_PRODUCTS = RAW_PRODUCTS.map(
        ([id, name, category, price, originalPrice, tag, rating, sold, variantLabel, variants, fileName, description]) => ({
            id,
            name,
            category,
            price,
            originalPrice,
            tag,
            rating,
            sold,
            variantLabel,
            variants,
            image: `tai_nguyen/hinh_anh/${fileName}`,
            description,
        })
    );

    // Xuất biến ra toàn cục để file xu_ly_cua_hang.js sử dụng
    root.SHOP_CONFIG = SHOP_CONFIG;
    root.SHOP_PRODUCTS = SHOP_PRODUCTS;

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = { SHOP_CONFIG, SHOP_PRODUCTS };
    }
})(typeof window !== 'undefined' ? window : globalThis);