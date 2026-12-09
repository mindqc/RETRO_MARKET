<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class EnsureCategoryProductsDemoSeeder extends Seeder
{
    private const MIN_APPROVED_PRODUCTS_PER_CATEGORY = 3;

    /**
     * Đảm bảo mọi danh mục trong bảng `categories` đều có tối thiểu 3 sản phẩm
     * ở trạng thái `APPROVED` (an toàn, không xóa dữ liệu hiện có).
     */
    public function run(): void
    {
        if (! Schema::hasTable('categories') || ! Schema::hasTable('products')) {
            $this->command?->warn('Thiếu bảng categories hoặc products. Bỏ qua EnsureCategoryProductsDemoSeeder.');
            return;
        }

        $categories = DB::table('categories')->orderBy('id')->get();
        if ($categories->isEmpty()) {
            $this->command?->warn('Bảng categories đang trống. Không có danh mục để bổ sung sản phẩm.');
            return;
        }

        $sellerIds = $this->resolveDemoSellerIds();
        if (empty($sellerIds)) {
            $this->command?->warn('Không tìm thấy tài khoản người bán trong bảng users. Bỏ qua EnsureCategoryProductsDemoSeeder.');
            return;
        }

        $brandIds = Schema::hasTable('brands')
            ? DB::table('brands')->orderBy('id')->pluck('id')->all()
            : [];

        $productColumns = array_flip(Schema::getColumnListing('products'));
        $hasProductImagesTable = Schema::hasTable('product_images');
        $imageColumns = $hasProductImagesTable
            ? array_flip(Schema::getColumnListing('product_images'))
            : [];

        $hasDeletedAt = isset($productColumns['deleted_at']);
        $locations = [
            '128 Lê Lợi, Phường Bến Thành, TP. Hồ Chí Minh',
            '45 Nguyễn Đình Chiểu, Phường Đa Kao, TP. Hồ Chí Minh',
            '19 Hàng Bạc, Phường Hàng Bạc, Hà Nội',
            '82 Bạch Đằng, Phường Hải Châu 1, Đà Nẵng',
            '64 Trần Phú, Phường Lộc Thọ, Khánh Hòa',
        ];

        $totalCreated = 0;
        $updatedCategories = 0;
        $sellerCursor = 0;

        foreach ($categories as $category) {
            $categoryId = (int) $category->id;
            $categoryName = trim((string) ($category->name ?? 'Đồ Vintage'));
            $categorySlug = trim((string) ($category->slug ?? ''));

            $approvedQuery = DB::table('products')
                ->where('category_id', $categoryId)
                ->where('status', 'APPROVED');

            if ($hasDeletedAt) {
                $approvedQuery->whereNull('deleted_at');
            }

            $approvedCount = $approvedQuery->count();

            if ($approvedCount >= self::MIN_APPROVED_PRODUCTS_PER_CATEGORY) {
                continue;
            }

            $needed = self::MIN_APPROVED_PRODUCTS_PER_CATEGORY - $approvedCount;
            $templates = $this->templatesForCategory($categoryName, $categorySlug);
            $now = now();

            DB::transaction(function () use (
                $needed,
                $approvedCount,
                $templates,
                $categoryId,
                $sellerIds,
                &$sellerCursor,
                $brandIds,
                $productColumns,
                $hasProductImagesTable,
                $imageColumns,
                $locations,
                $now,
                &$totalCreated
            ) {
                for ($i = 0; $i < $needed; $i++) {
                    $slotIndex = ($approvedCount + $i) % count($templates);
                    $template = $templates[$slotIndex];

                    $sellerId = $sellerIds[$sellerCursor % count($sellerIds)];
                    $location = $locations[$sellerCursor % count($locations)];
                    $brandId = ! empty($brandIds)
                        ? $brandIds[$sellerCursor % count($brandIds)]
                        : null;
                    $sellerCursor++;

                    $title = $template['title'];
                    $price = (int) $template['price'];
                    $slugBase = Str::slug($title);
                    if ($slugBase === '') {
                        $slugBase = 'vintage-item';
                    }
                    $uniqueSlug = $slugBase . '-c' . $categoryId . '-' . Str::lower(Str::random(6));

                    $productPayload = [];

                    if (isset($productColumns['product_code'])) {
                        $productPayload['product_code'] = 'PRD-' . $now->format('Y') . '-' . strtoupper(Str::random(8));
                    }

                    if (isset($productColumns['seller_id'])) {
                        $productPayload['seller_id'] = $sellerId;
                    } elseif (isset($productColumns['user_id'])) {
                        $productPayload['user_id'] = $sellerId;
                    }

                    if (isset($productColumns['category_id'])) {
                        $productPayload['category_id'] = $categoryId;
                    }
                    if (isset($productColumns['brand_id'])) {
                        $productPayload['brand_id'] = $brandId;
                    }
                    if (isset($productColumns['brand_name'])) {
                        $productPayload['brand_name'] = $template['brand_name'];
                    }
                    if (isset($productColumns['title'])) {
                        $productPayload['title'] = $title;
                    } elseif (isset($productColumns['name'])) {
                        $productPayload['name'] = $title;
                    }
                    if (isset($productColumns['slug'])) {
                        $productPayload['slug'] = $uniqueSlug;
                    }
                    if (isset($productColumns['description'])) {
                        $productPayload['description'] = $template['description'];
                    }
                    if (isset($productColumns['price'])) {
                        $productPayload['price'] = $price;
                    }
                    if (isset($productColumns['original_price'])) {
                        $productPayload['original_price'] = (int) round($price * 1.25 / 10000) * 10000;
                    }
                    if (isset($productColumns['quantity'])) {
                        $productPayload['quantity'] = 1;
                    }
                    if (isset($productColumns['stock_quantity'])) {
                        $productPayload['stock_quantity'] = 1;
                    }
                    if (isset($productColumns['condition'])) {
                        $productPayload['condition'] = $template['condition'];
                    }
                    if (isset($productColumns['defect_info'])) {
                        $productPayload['defect_info'] = $template['defect_info'];
                    }
                    if (isset($productColumns['size'])) {
                        $productPayload['size'] = $template['size'];
                    }
                    if (isset($productColumns['color'])) {
                        $productPayload['color'] = $template['color'];
                    }
                    if (isset($productColumns['material'])) {
                        $productPayload['material'] = $template['material'];
                    }
                    if (isset($productColumns['era'])) {
                        $productPayload['era'] = $template['era'];
                    }
                    if (isset($productColumns['listing_type'])) {
                        $productPayload['listing_type'] = 'FIXED_PRICE';
                    }
                    if (isset($productColumns['status'])) {
                        $productPayload['status'] = 'APPROVED';
                    }
                    if (isset($productColumns['location'])) {
                        $productPayload['location'] = $location;
                    }
                    if (isset($productColumns['shipping_note'])) {
                        $productPayload['shipping_note'] = 'SPX Express';
                    }
                    if (isset($productColumns['authenticity_committed'])) {
                        $productPayload['authenticity_committed'] = true;
                    }
                    if (isset($productColumns['label_image_url'])) {
                        $productPayload['label_image_url'] = $template['images'][0];
                    }
                    if (isset($productColumns['verification_image_url'])) {
                        $productPayload['verification_image_url'] = $template['images'][0];
                    }
                    if (isset($productColumns['approved_at'])) {
                        $productPayload['approved_at'] = $now;
                    }
                    if (isset($productColumns['published_at'])) {
                        $productPayload['published_at'] = $now;
                    }
                    if (isset($productColumns['view_count'])) {
                        $productPayload['view_count'] = 25 + ($slotIndex * 19);
                    }
                    if (isset($productColumns['views_count'])) {
                        $productPayload['views_count'] = 25 + ($slotIndex * 19);
                    }
                    if (isset($productColumns['created_at'])) {
                        $productPayload['created_at'] = $now;
                    }
                    if (isset($productColumns['updated_at'])) {
                        $productPayload['updated_at'] = $now;
                    }

                    $productId = DB::table('products')->insertGetId($productPayload);

                    if ($hasProductImagesTable) {
                        $this->insertProductImages(
                            $productId,
                            $template['images'],
                            $imageColumns,
                            $now
                        );
                    }

                    $totalCreated++;
                }
            });

            $updatedCategories++;
        }

        $this->command?->info(
            "EnsureCategoryProductsDemoSeeder hoàn tất: đã kiểm tra {$categories->count()} danh mục, bổ sung {$totalCreated} sản phẩm APPROVED cho {$updatedCategories} danh mục."
        );
    }

    /**
     * Lấy danh sách user ID đóng vai trò người bán mẫu hiện có trong bảng `users`.
     *
     * @return array<int, int>
     */
    private function resolveDemoSellerIds(): array
    {
        $hasStatus = Schema::hasColumn('users', 'status');
        $hasRole = Schema::hasColumn('users', 'role');

        if (Schema::hasTable('seller_profiles') && Schema::hasColumn('seller_profiles', 'user_id')) {
            $query = DB::table('users')
                ->join('seller_profiles', 'seller_profiles.user_id', '=', 'users.id');

            if ($hasStatus) {
                $query->where('users.status', 'ACTIVE');
            }
            if ($hasRole) {
                $query->whereNotIn(DB::raw('UPPER(users.role)'), ['ADMIN', 'MODERATOR', 'SUPPORT']);
            }

            $ids = $query->orderBy('users.id')->pluck('users.id')->map(fn ($id) => (int) $id)->all();
            if (! empty($ids)) {
                return $ids;
            }
        }

        $query = DB::table('users');
        if ($hasStatus) {
            $query->where('status', 'ACTIVE');
        }
        if ($hasRole) {
            $query->whereNotIn(DB::raw('UPPER(role)'), ['ADMIN', 'MODERATOR', 'SUPPORT']);
        }

        $ids = $query->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (! empty($ids)) {
            return $ids;
        }

        return DB::table('users')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Chèn bản ghi ảnh thật từ Unsplash vào bảng `product_images`.
     *
     * @param  array<int, string>  $imageUrls
     * @param  array<string, int>  $imageColumns
     */
    private function insertProductImages(
        int $productId,
        array $imageUrls,
        array $imageColumns,
        mixed $now
    ): void {
        foreach (array_values($imageUrls) as $order => $url) {
            $payload = [];

            if (isset($imageColumns['product_id'])) {
                $payload['product_id'] = $productId;
            }
            if (isset($imageColumns['image_url'])) {
                $payload['image_url'] = $url;
            } elseif (isset($imageColumns['url'])) {
                $payload['url'] = $url;
            } elseif (isset($imageColumns['path'])) {
                $payload['path'] = $url;
            }

            if (isset($imageColumns['is_primary'])) {
                $payload['is_primary'] = $order === 0;
            }
            if (isset($imageColumns['sort_order'])) {
                $payload['sort_order'] = $order;
            } elseif (isset($imageColumns['display_order'])) {
                $payload['display_order'] = $order;
            } elseif (isset($imageColumns['position'])) {
                $payload['position'] = $order;
            }

            if (isset($imageColumns['created_at'])) {
                $payload['created_at'] = $now;
            }
            if (isset($imageColumns['updated_at'])) {
                $payload['updated_at'] = $now;
            }

            if (! empty($payload)) {
                DB::table('product_images')->insert($payload);
            }
        }
    }

    /**
     * Tạo bộ 3 mẫu sản phẩm tiếng Việt tự nhiên đúng chủ đề theo tên/slug danh mục.
     *
     * @return array<int, array<string, mixed>>
     */
    private function templatesForCategory(string $categoryName, string $categorySlug): array
    {
        $haystack = Str::lower(Str::ascii($categoryName . ' ' . $categorySlug));

        // 1. Áo khoác denim / Denim Jacket
        if (
            Str::contains($haystack, ['denim', 'jean', 'bo']) &&
            Str::contains($haystack, ['ao', 'khoac', 'jacket', 'outerwear'])
        ) {
            return [
                [
                    'title' => 'Áo khoác Denim Levi\'s Trucker 90s wash xanh cổ điển',
                    'brand_name' => 'Levi\'s Vintage',
                    'price' => 890000,
                    'condition' => 'GOOD',
                    'size' => 'L',
                    'color' => 'Xanh Indigo Wash',
                    'material' => 'Denim 100% Cotton 13.5oz',
                    'era' => '1990s',
                    'defect_info' => 'Sờn nhẹ tự nhiên ở viền cổ tay và gấu áo, nút đồng nguyên bản chắc chắn.',
                    'description' => 'Áo khoác denim form boxy thập niên 90, chất vải dày dặn đứng phom, lên màu fade tự nhiên rất đẹp khi phối layer.',
                    'images' => [
                        'https://images.unsplash.com/photo-1576995853123-5a10305d93c0?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1551537482-f2075a1d41f2?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
                [
                    'title' => 'Áo khoác Denim Wrangler lót lông cừu Sherpa ấm áp',
                    'brand_name' => 'Wrangler',
                    'price' => 1150000,
                    'condition' => 'LIKE_NEW',
                    'size' => 'XL',
                    'color' => 'Xanh Chàm Đậm',
                    'material' => 'Denim lót Sherpa',
                    'era' => '1990s',
                    'defect_info' => 'Lớp lông lót còn dày mịn, có dấu hiệu sử dụng rất nhẹ ở mép túi ngực.',
                    'description' => 'Áo khoác denim lót cừu phong cách Americana mùa đông, giữ ấm tốt, dễ phối cùng áo thun trắng và quần chinos.',
                    'images' => [
                        'https://images.unsplash.com/photo-1551537482-f2075a1d41f2?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1576995853123-5a10305d93c0?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
                [
                    'title' => 'Áo khoác Jean Lee Storm Rider phom rộng Vintage',
                    'brand_name' => 'Lee Vintage',
                    'price' => 760000,
                    'condition' => 'VINTAGE_WORN',
                    'size' => 'M',
                    'color' => 'Xanh Bạc Wash',
                    'material' => 'Denim Cotton',
                    'era' => '1980s',
                    'defect_info' => 'Phai màu đều kiểu retro ở vai áo, không rách thủng, đường chỉ may nguyên zin.',
                    'description' => 'Mẫu áo khoác jean kinh điển với cổ nhung tăm nổi bật, phù hợp phong cách workwear và retro đường phố.',
                    'images' => [
                        'https://images.unsplash.com/photo-1544022613-e87ca75a784a?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1576995853123-5a10305d93c0?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
            ];
        }

        // 2. Quần Jeans / Flare Jeans / Denim
        if (Str::contains($haystack, ['jean', 'flare', 'denim'])) {
            return [
                [
                    'title' => 'Quần Jeans Levi\'s 501 ống đứng Vintage 90s màu xanh nhạt',
                    'brand_name' => 'Levi\'s',
                    'price' => 650000,
                    'condition' => 'GOOD',
                    'size' => '31',
                    'color' => 'Xanh Wash Nhạt',
                    'material' => '100% Cotton Denim',
                    'era' => '1990s',
                    'defect_info' => 'Gấu quần có vết sờn nhẹ tự nhiên theo thời gian, khuy cài đầy đủ.',
                    'description' => 'Quần jeans Levi\'s 501 button-fly kinh điển, dáng ống đứng dễ mặc, chất denim cotton không co giãn lên form cực chuẩn.',
                    'images' => [
                        'https://images.unsplash.com/photo-1542272604-787c3835535d?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1541099649105-f69ad21f3246?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
                [
                    'title' => 'Quần Jeans ống loe Y2K lưng cao tôn dáng màu chàm',
                    'brand_name' => 'Edwin Vintage',
                    'price' => 540000,
                    'condition' => 'LIKE_NEW',
                    'size' => '29',
                    'color' => 'Xanh Chàm',
                    'material' => 'Denim Nhật 12oz',
                    'era' => '2000s',
                    'defect_info' => 'Màu còn đậm trên 92%, không ố bẩn hay mất phom.',
                    'description' => 'Quần jeans ống loe nhẹ phong cách Y2K, đường may chỉ vàng nổi bật, phối cực hợp với boots cổ thấp hoặc sneakers retro.',
                    'images' => [
                        'https://images.unsplash.com/photo-1541099649105-f69ad21f3246?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1542272604-787c3835535d?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
                [
                    'title' => 'Quần Jeans Carhartt Carpenter ống rộng Workwear đen khói',
                    'brand_name' => 'Carhartt',
                    'price' => 780000,
                    'condition' => 'VINTAGE_WORN',
                    'size' => '32',
                    'color' => 'Đen Wash Khói',
                    'material' => 'Heavyweight Denim',
                    'era' => '1990s',
                    'defect_info' => 'Bạc màu nhẹ phần đầu gối tạo hiệu ứng vintage bụi bặm, khóa kéo YKK mượt.',
                    'description' => 'Quần jeans túi hộp công nhân chính hãng Carhartt, phom rộng thoải mái, chất vải siêu bền thích hợp mặc hằng ngày.',
                    'images' => [
                        'https://images.unsplash.com/photo-1604176354204-9268737828e4?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1542272604-787c3835535d?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
            ];
        }

        // 3. Áo thun / American Tee / Boxy Tee / T-Shirt
        if (Str::contains($haystack, ['thun', 'tee', 't-shirt', 'boxy', 'polo'])) {
            return [
                [
                    'title' => 'Áo thun Mỹ Vintage 90s form boxy in hình cổ điển màu đen wash',
                    'brand_name' => 'Fruit of the Loom',
                    'price' => 280000,
                    'condition' => 'GOOD',
                    'size' => 'L',
                    'color' => 'Đen Than Wash',
                    'material' => '100% Cotton Mỹ',
                    'era' => '1990s',
                    'defect_info' => 'Hình in rạn nhẹ đúng chất vintage, vải mềm không xù lông, không lỗ kim.',
                    'description' => 'Áo thun 2hand Mỹ may ống thân không đường sườn, phom rộng vai xuôi, cổ bo dày dặn mặc cực thoáng mát.',
                    'images' => [
                        'https://images.unsplash.com/photo-1521572163474-6864f9cf17ab?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1583743814966-8936f5b7be1a?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
                [
                    'title' => 'Áo thun Boxy Heavyweight màu kem bơ tối giản',
                    'brand_name' => 'Champion Vintage',
                    'price' => 240000,
                    'condition' => 'LIKE_NEW',
                    'size' => 'M',
                    'color' => 'Kem Bơ',
                    'material' => 'Cotton 260gsm',
                    'era' => '2000s',
                    'defect_info' => 'Gần như mới, tem cổ còn nguyên sắc nét, không vết ố vàng.',
                    'description' => 'Áo thun trơn dáng boxy ngắn vừa hông, chất cotton dày đứng phom, dễ phối cùng quần jeans ống rộng hoặc quần kaki.',
                    'images' => [
                        'https://images.unsplash.com/photo-1576566588028-4147f3842f27?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1521572163474-6864f9cf17ab?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
                [
                    'title' => 'Áo thun Graphic Retro màu xanh rêu wash bạc cổ tròn',
                    'brand_name' => 'Gildan Heavy Cotton',
                    'price' => 210000,
                    'condition' => 'GOOD',
                    'size' => 'XL',
                    'color' => 'Xanh Rêu Wash',
                    'material' => '100% Cotton',
                    'era' => '1990s',
                    'defect_info' => 'Phai màu nhẹ đồng đều ở vai áo, cổ áo vẫn ôm phom tốt.',
                    'description' => 'Áo thun oversize phong cách retro đường phố, tông màu xanh rêu trầm ấm dễ mặc cho cả nam và nữ.',
                    'images' => [
                        'https://images.unsplash.com/photo-1583743814966-8936f5b7be1a?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1576566588028-4147f3842f27?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
            ];
        }

        // 4. Áo sơ mi / Vintage Shirt / Flannel
        if (Str::contains($haystack, ['so mi', 'shirt', 'flannel', 'oxford'])) {
            return [
                [
                    'title' => 'Áo sơ mi Flannel kẻ caro đỏ rượu Vintage chất dạ mềm',
                    'brand_name' => 'Pendleton Vintage',
                    'price' => 390000,
                    'condition' => 'GOOD',
                    'size' => 'L',
                    'color' => 'Đỏ Rượu / Kem',
                    'material' => 'Cotton Flannel Chải Bông',
                    'era' => '1990s',
                    'defect_info' => 'Xù bông nhẹ tự nhiên đặc trưng vải flannel, đầy đủ cúc zin.',
                    'description' => 'Sơ mi flannel kẻ caro ấm áp mang hơi hướng Giáng sinh cổ điển, mặc khoác ngoài áo thun trắng cực kỳ nổi bật.',
                    'images' => [
                        'https://images.unsplash.com/photo-1596755094514-f87e34085b2c?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1602810318383-e386cc2a3ccf?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
                [
                    'title' => 'Áo sơ mi Oxford Ralph Lauren kẻ sọc xanh nhạt phom Classic',
                    'brand_name' => 'Polo Ralph Lauren',
                    'price' => 480000,
                    'condition' => 'LIKE_NEW',
                    'size' => 'M',
                    'color' => 'Xanh Dương Sọc Trắng',
                    'material' => 'Cotton Oxford Dày',
                    'era' => '2000s',
                    'defect_info' => 'Cổ và cổ tay sạch sẽ không ố, logo thêu sắc nét.',
                    'description' => 'Áo sơ mi cổ cài nút Oxford phong cách preppy cổ điển, chất vải mềm mịn, mặc đi học hay đi làm đều lịch sự.',
                    'images' => [
                        'https://images.unsplash.com/photo-1602810318383-e386cc2a3ccf?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1598033129183-c4f50c736f10?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
                [
                    'title' => 'Áo sơ mi nhung tăm Corduroy màu nâu hạt dẻ cổ điển',
                    'brand_name' => 'L.L.Bean Vintage',
                    'price' => 430000,
                    'condition' => 'GOOD',
                    'size' => 'L',
                    'color' => 'Nâu Hạt Dẻ',
                    'material' => 'Nhung Tăm Cotton',
                    'era' => '1990s',
                    'defect_info' => 'Gân nhung còn rõ đẹp, có dấu hiệu mặc nhẹ ở khuỷu tay.',
                    'description' => 'Sơ mi nhung tăm tăm nhỏ mềm mại, sắc nâu trầm ấm áp, dễ mặc như áo khoác mỏng trong tiết trời se lạnh.',
                    'images' => [
                        'https://images.unsplash.com/photo-1598033129183-c4f50c736f10?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1596755094514-f87e34085b2c?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
            ];
        }

        // 5. Áo len / Sweater / Hoodie / Cardigan
        if (Str::contains($haystack, ['len', 'sweater', 'hoodie', 'cardigan', 'ni', 'knit'])) {
            return [
                [
                    'title' => 'Áo len Cardigan đan vặn thừng màu kem ấm áp Vintage',
                    'brand_name' => 'Edinburgh Woollen',
                    'price' => 460000,
                    'condition' => 'LIKE_NEW',
                    'size' => 'M',
                    'color' => 'Kem Sữa',
                    'material' => 'Len Lông Cừu Pha Cotton',
                    'era' => '1990s',
                    'defect_info' => 'Sợi len còn dày đều, không bung chỉ hay giãn cổ tay.',
                    'description' => 'Áo cardigan họa tiết vặn thừng cổ điển phối cúc gỗ mộc mạc, giữ ấm tốt và rất hợp không khí mùa lễ hội.',
                    'images' => [
                        'https://images.unsplash.com/photo-1620799140408-edc6dcb6d633?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1556905055-8f358a7a47b2?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
                [
                    'title' => 'Áo nỉ Sweater Champion Reverse Weave màu xanh rêu cổ tròn',
                    'brand_name' => 'Champion',
                    'price' => 590000,
                    'condition' => 'GOOD',
                    'size' => 'L',
                    'color' => 'Xanh Rêu Đậm',
                    'material' => 'Nỉ Bông Dày 400gsm',
                    'era' => '1990s',
                    'defect_info' => 'Phai màu nhẹ phần bo cổ tay, chất vải dày nặng tay không rách.',
                    'description' => 'Sweater nỉ Reverse Weave đình đám với bo hông co giãn chống bai dão, phom rộng thoải mái chuẩn phong cách Mỹ.',
                    'images' => [
                        'https://images.unsplash.com/photo-1556905055-8f358a7a47b2?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1620799140408-edc6dcb6d633?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
                [
                    'title' => 'Áo len cổ lọ dệt kim họa tiết Bắc Âu màu đỏ đô trầm',
                    'brand_name' => 'Nordic Knit Vintage',
                    'price' => 380000,
                    'condition' => 'GOOD',
                    'size' => 'M',
                    'color' => 'Đỏ Đô / Kem',
                    'material' => 'Len Dệt Kim Mềm',
                    'era' => '1990s',
                    'defect_info' => 'Xù nhẹ không đáng kể ở mặt trong, mặt ngoài họa tiết rõ nét.',
                    'description' => 'Áo len dệt họa tiết Fair Isle cổ điển, chất len mềm không gây ngứa, lên ảnh cực đẹp cho những ngày se lạnh.',
                    'images' => [
                        'https://images.unsplash.com/photo-1576566588028-4147f3842f27?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1620799140408-edc6dcb6d633?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
            ];
        }

        // 6. Áo khoác / Outerwear / Jacket / Coat / Blazer
        if (Str::contains($haystack, ['khoac', 'outerwear', 'jacket', 'coat', 'blazer', 'varsity', 'bomber'])) {
            return [
                [
                    'title' => 'Áo khoác Varsity len phối tay da Vintage màu xanh rừng',
                    'brand_name' => 'DeLONG Vintage',
                    'price' => 1350000,
                    'condition' => 'GOOD',
                    'size' => 'L',
                    'color' => 'Xanh Rừng / Kem',
                    'material' => 'Dạ Len & Da Bò Thật',
                    'era' => '1990s',
                    'defect_info' => 'Tay da có nếp nhăn tự nhiên nhẹ theo thời gian, cúc bấm sáng đẹp.',
                    'description' => 'Áo khoác bóng chày Varsity chính hiệu thập niên 90, thân dạ dày ấm phối tay da kem nổi bật, đậm chất học đường Mỹ.',
                    'images' => [
                        'https://images.unsplash.com/photo-1591047139829-d91aecb6caea?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1551028719-00167b16eac5?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
                [
                    'title' => 'Áo khoác Da Biker Retro màu nâu socola dáng cổ điển',
                    'brand_name' => 'Schott Vintage',
                    'price' => 1750000,
                    'condition' => 'VINTAGE_WORN',
                    'size' => 'M',
                    'color' => 'Nâu Socola',
                    'material' => '100% Da Bò Thật',
                    'era' => '1980s',
                    'defect_info' => 'Da lên patina bóng đẹp tự nhiên ở mép gập, lớp lót trong nguyên vẹn.',
                    'description' => 'Áo khoác da thật cao cấp, khóa kéo kim loại chắc chắn, càng mặc càng mềm và đẹp theo năm tháng.',
                    'images' => [
                        'https://images.unsplash.com/photo-1551028719-00167b16eac5?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1544022613-e87ca75a784a?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
                [
                    'title' => 'Áo khoác Workwear Carhartt Detroit Canvas màu nâu đất',
                    'brand_name' => 'Carhartt',
                    'price' => 1490000,
                    'condition' => 'GOOD',
                    'size' => 'L',
                    'color' => 'Nâu Đất',
                    'material' => 'Cotton Duck Canvas 12oz',
                    'era' => '1990s',
                    'defect_info' => 'Bạc màu nhẹ tự nhiên ở viền túi, cổ nhung tăm còn rất đẹp.',
                    'description' => 'Áo khoác Detroit lót chăn kẻ sọc huyền thoại của giới sưu tầm đồ si, bền bỉ và cực dễ phối đồ.',
                    'images' => [
                        'https://images.unsplash.com/photo-1544022613-e87ca75a784a?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1591047139829-d91aecb6caea?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
            ];
        }

        // 7. Quần dài / Trousers / Pants / Kaki / Shorts
        if (Str::contains($haystack, ['quan', 'trouser', 'pant', 'kaki', 'chino', 'short', 'cargo'])) {
            return [
                [
                    'title' => 'Quần Kaki Dickies 874 ống suông màu be cổ điển',
                    'brand_name' => 'Dickies',
                    'price' => 360000,
                    'condition' => 'LIKE_NEW',
                    'size' => '31',
                    'color' => 'Be Cát',
                    'material' => 'Twill Cotton Poly Dày',
                    'era' => '2000s',
                    'defect_info' => 'Vải còn phẳng đẹp, ly quần sắc nét, không vết ố hay sờn gấu.',
                    'description' => 'Quần kaki ống suông Dickies 874 bền bỉ, ít nhăn, giữ phom cực tốt cho phong cách streetwear lẫn smart-casual.',
                    'images' => [
                        'https://images.unsplash.com/photo-1473966968600-fa801b869a1a?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1624378439575-d8705ad7ae80?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
                [
                    'title' => 'Quần Tây xếp ly Vintage 90s màu nâu cà phê ống rộng',
                    'brand_name' => 'Polo Ralph Lauren',
                    'price' => 450000,
                    'condition' => 'GOOD',
                    'size' => '30',
                    'color' => 'Nâu Cà Phê',
                    'material' => 'Len Pha Mềm Rũ',
                    'era' => '1990s',
                    'defect_info' => 'Đã giặt hấp sạch sẽ, phần lưng bên trong có dấu hiệu sử dụng nhẹ.',
                    'description' => 'Quần tây hai ly cổ điển mang phong cách Parisian & Vintage Editorial, chất vải rũ mượt tôn chiều cao.',
                    'images' => [
                        'https://images.unsplash.com/photo-1594633312681-425c7b97ccd1?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1473966968600-fa801b869a1a?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
                [
                    'title' => 'Quần Cargo túi hộp Vintage quân đội màu xanh ô liu',
                    'brand_name' => 'Alpha Industries',
                    'price' => 520000,
                    'condition' => 'GOOD',
                    'size' => '32',
                    'color' => 'Xanh Ô Liu',
                    'material' => 'Cotton Ripstop',
                    'era' => '1990s',
                    'defect_info' => 'Phai nhẹ ở nắp túi hộp tạo chất bụi bặm, dây rút gấu nguyên vẹn.',
                    'description' => 'Quần cargo vải ripstop caro chống rách cực bền, nhiều túi tiện dụng, phom rộng cá tính.',
                    'images' => [
                        'https://images.unsplash.com/photo-1624378439575-d8705ad7ae80?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1594633312681-425c7b97ccd1?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
            ];
        }

        // 8. Váy / Đầm / Chân váy
        if (Str::contains($haystack, ['vay', 'dam', 'dress', 'skirt'])) {
            return [
                [
                    'title' => 'Đầm Midi hoa nhí Vintage cổ vuông tay phồng màu kem',
                    'brand_name' => 'Laura Ashley Vintage',
                    'price' => 420000,
                    'condition' => 'LIKE_NEW',
                    'size' => 'S',
                    'color' => 'Kem Hoa Nhí',
                    'material' => '100% Cotton Mềm',
                    'era' => '1990s',
                    'defect_info' => 'Độ mới 95%, khóa kéo ẩn mượt, không rút sợi hay ố màu.',
                    'description' => 'Thiết kế đầm midi cổ điển ngọt ngào với phần eo chiết nhẹ và chân váy xòe bay bổng.',
                    'images' => [
                        'https://images.unsplash.com/photo-1595777457583-95e059d581b8?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1572804013309-59a88b7e92f1?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
                [
                    'title' => 'Chân váy dạ kẻ caro xếp ly phong cách học đường Retro',
                    'brand_name' => 'Burberrys Vintage',
                    'price' => 560000,
                    'condition' => 'GOOD',
                    'size' => 'M',
                    'color' => 'Nâu Caro Đỏ',
                    'material' => 'Dạ Len Cao Cấp',
                    'era' => '1990s',
                    'defect_info' => 'Nếp ly còn giữ đẹp, cúc cài bên hông nguyên bản.',
                    'description' => 'Chân váy dạ xếp ly tông trầm ấm, rất dễ phối cùng áo len cổ lọ và giày loafer da cổ điển.',
                    'images' => [
                        'https://images.unsplash.com/photo-1572804013309-59a88b7e92f1?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1515372039744-b8f02a3ae446?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
                [
                    'title' => 'Đầm nhung cổ điển màu đỏ rượu vang tay dài dự tiệc',
                    'brand_name' => 'Monsoon Vintage',
                    'price' => 490000,
                    'condition' => 'LIKE_NEW',
                    'size' => 'M',
                    'color' => 'Đỏ Rượu Vang',
                    'material' => 'Nhung Mịn Co Giãn Nhẹ',
                    'era' => '1990s',
                    'defect_info' => 'Mặt nhung mịn đều, không bạc màu hay xước vải.',
                    'description' => 'Chiếc đầm nhung màu burgundy sang trọng, tôn da và cực kỳ phù hợp cho những buổi tiệc tối mùa đông.',
                    'images' => [
                        'https://images.unsplash.com/photo-1515372039744-b8f02a3ae446?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1595777457583-95e059d581b8?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
            ];
        }

        // 9. Giày dép / Sneakers / Boots / Loafer
        if (Str::contains($haystack, ['giay', 'sneaker', 'boot', 'dep', 'shoe', 'loafer'])) {
            return [
                [
                    'title' => 'Giày Sneakers Converse Chuck 70 cổ cao màu trắng ngà Vintage',
                    'brand_name' => 'Converse',
                    'price' => 790000,
                    'condition' => 'GOOD',
                    'size' => '41',
                    'color' => 'Trắng Ngà Parchment',
                    'material' => 'Canvas Dày & Đế Cao Su',
                    'era' => '2010s',
                    'defect_info' => 'Đế cao su hơi ngả màu tự nhiên ở gót, mòn gót dưới 10%, lót trong sạch sẽ.',
                    'description' => 'Đôi Chuck 70 kinh điển với đế bóng màu kem cổ điển, dễ phối với mọi trang phục đồ si hằng ngày.',
                    'images' => [
                        'https://images.unsplash.com/photo-1525966222134-fcfa99b8ae77?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1549298916-b41d501d3772?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
                [
                    'title' => 'Giày Sneaker Retro Runner da lộn phối đỏ gạch cổ điển',
                    'brand_name' => 'New Balance',
                    'price' => 1120000,
                    'condition' => 'LIKE_NEW',
                    'size' => '42',
                    'color' => 'Đỏ Gạch / Xám',
                    'material' => 'Da Lộn & Lưới Mesh',
                    'era' => '2000s',
                    'defect_info' => 'Độ mới 93%, da lộn còn mịn, đã vệ sinh khử mùi chuyên sâu.',
                    'description' => 'Giày chạy bộ retro êm ái, thiết kế phối màu nổi bật, ôm chân tốt khi di chuyển cả ngày.',
                    'images' => [
                        'https://images.unsplash.com/photo-1542291026-7eec264c27ff?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1525966222134-fcfa99b8ae77?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
                [
                    'title' => 'Giày Boots da thật Dr. Martens 1460 8 lỗ màu nâu cánh gián',
                    'brand_name' => 'Dr. Martens',
                    'price' => 1580000,
                    'condition' => 'GOOD',
                    'size' => '40',
                    'color' => 'Nâu Cánh Gián',
                    'material' => 'Da Bò Smooth Leather',
                    'era' => '2000s',
                    'defect_info' => 'Có nếp nhăn mũi giày tự nhiên khi đi, đường chỉ vàng đế AirWair nguyên vẹn.',
                    'description' => 'Đôi boots 8 lỗ biểu tượng cực bền bỉ, đã break-in mềm chân, phối cùng quần jeans hay chân váy đều chất.',
                    'images' => [
                        'https://images.unsplash.com/photo-1549298916-b41d501d3772?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1542291026-7eec264c27ff?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
            ];
        }

        // 10. Túi xách / Balo / Ví da / Leather Bags
        if (Str::contains($haystack, ['tui', 'bag', 'balo', 'ba lo', 'vi ', 'wallet', 'clutch', 'tote'])) {
            return [
                [
                    'title' => 'Túi đeo chéo Coach Vintage da bò nguyên tấm màu nâu bò',
                    'brand_name' => 'Coach Vintage',
                    'price' => 1450000,
                    'condition' => 'GOOD',
                    'size' => '24x18cm',
                    'color' => 'Nâu Bò Tan',
                    'material' => 'Da Bò Glove-Tanned Thật',
                    'era' => '1990s',
                    'defect_info' => 'Khóa đồng thau có lớp oxy hóa nhẹ cổ điển, bề mặt da có vết xước mờ rất nhỏ.',
                    'description' => 'Túi da thật dòng cổ điển của Coach với chất da dày mộc tự nhiên, khóa xoay đồng nguyên bản, kèm tag da đầy đủ.',
                    'images' => [
                        'https://images.unsplash.com/photo-1548036328-c9fa89d128fa?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1590874103328-eac38a683ce7?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
                [
                    'title' => 'Túi xách tay Tote da mềm màu nâu hạt dẻ đựng vừa laptop 14 inch',
                    'brand_name' => 'Fossil Vintage',
                    'price' => 980000,
                    'condition' => 'LIKE_NEW',
                    'size' => '36x28cm',
                    'color' => 'Nâu Hạt Dẻ',
                    'material' => 'Da Bò Hạt Mềm',
                    'era' => '2010s',
                    'defect_info' => 'Bốn góc đáy túi còn nguyên đẹp không tróc, lớp lót vải cotton sạch.',
                    'description' => 'Túi tote da thật dáng thanh lịch, nhiều ngăn phụ tiện sắp xếp sổ tay và laptop, phù hợp đi làm và đi cà phê.',
                    'images' => [
                        'https://images.unsplash.com/photo-1590874103328-eac38a683ce7?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1548036328-c9fa89d128fa?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
                [
                    'title' => 'Balo Canvas phối quai da bò phong cách dã ngoại Retro',
                    'brand_name' => 'Herschel Vintage',
                    'price' => 620000,
                    'condition' => 'GOOD',
                    'size' => '42x30cm',
                    'color' => 'Xanh Rêu / Da Nâu',
                    'material' => 'Canvas Chống Thấm Nhẹ & Da',
                    'era' => '2010s',
                    'defect_info' => 'Quai đeo chắc chắn, có vết phai màu nhẹ ở đáy balo.',
                    'description' => 'Balo vải bố dày dặn phối khóa cài da cổ điển, ngăn chống sốc rộng rãi thích hợp đi học hoặc du lịch ngắn ngày.',
                    'images' => [
                        'https://images.unsplash.com/photo-1553062407-98eeb64c6a62?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1548036328-c9fa89d128fa?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
            ];
        }

        // 11. Đồng hồ / Watches
        if (Str::contains($haystack, ['dong ho', 'watch', 'timepiece'])) {
            return [
                [
                    'title' => 'Đồng hồ cơ Seiko 5 Vintage mặt số vàng Champagne 37mm',
                    'brand_name' => 'Seiko Japan',
                    'price' => 1650000,
                    'condition' => 'GOOD',
                    'size' => '37mm',
                    'color' => 'Vàng Champagne / Bạc',
                    'material' => 'Thép Không Gỉ 316L',
                    'era' => '1980s',
                    'defect_info' => 'Kính khoáng có xước dăm nhẹ khó thấy, máy tự động đã lau dầu chạy chuẩn giờ.',
                    'description' => 'Mẫu Seiko 5 nội địa Nhật cổ điển với lịch thứ ngày góc 3 giờ, thiết kế gọn gàng ôm cổ tay người Việt.',
                    'images' => [
                        'https://images.unsplash.com/photo-1524592094714-0f0654e20314?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1522312346375-d1a52e2b99b3?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
                [
                    'title' => 'Đồng hồ Casio Tank Vintage dây da nâu mặt chữ nhật cổ điển',
                    'brand_name' => 'Casio Japan',
                    'price' => 680000,
                    'condition' => 'LIKE_NEW',
                    'size' => '28x34mm',
                    'color' => 'Trắng Kem / Nâu',
                    'material' => 'Vỏ Mạ Vàng & Dây Da',
                    'era' => '1990s',
                    'defect_info' => 'Mặt kính sáng trong, đã thay pin Nhật mới, dây da mềm còn rất đẹp.',
                    'description' => 'Đồng hồ dáng Tank thanh lịch đậm chất cổ điển châu Âu, cọc số La Mã sắc nét, đeo nam hay nữ đều sang.',
                    'images' => [
                        'https://images.unsplash.com/photo-1522312346375-d1a52e2b99b3?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1508685096489-7aacd43bd3b1?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
                [
                    'title' => 'Đồng hồ Citizen Quartz Vintage mặt đen tối giản dây lưới thép',
                    'brand_name' => 'Citizen',
                    'price' => 1190000,
                    'condition' => 'GOOD',
                    'size' => '36mm',
                    'color' => 'Đen / Bạc',
                    'material' => 'Thép Không Gỉ',
                    'era' => '1990s',
                    'defect_info' => 'Vỏ thép có xước lông mèo nhẹ khi sử dụng, hoạt động ổn định.',
                    'description' => 'Thiết kế mặt số tối giản kim thanh mảnh, dây lưới Milanese dễ điều chỉnh kích cỡ cổ tay.',
                    'images' => [
                        'https://images.unsplash.com/photo-1508685096489-7aacd43bd3b1?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1524592094714-0f0654e20314?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
            ];
        }

        // 12. Máy ảnh phim / Đồ công nghệ retro / Sưu tầm
        if (Str::contains($haystack, ['may anh', 'camera', 'film', 'phim', 'tech', 'cong nghe', 'suu tam', 'vinyl', 'dia than'])) {
            return [
                [
                    'title' => 'Máy ảnh phim Canon AE-1 Program kèm ống kính 50mm f/1.8',
                    'brand_name' => 'Canon Japan',
                    'price' => 1850000,
                    'condition' => 'GOOD',
                    'size' => '35mm SLR',
                    'color' => 'Bạc / Đen',
                    'material' => 'Hợp Kim & Da Bọc',
                    'era' => '1980s',
                    'defect_info' => 'Thân máy có vết cấn nhẹ ở góc đáy, đo sáng và tốc độ màn trập hoạt động chính xác, kính trong không mốc rễ.',
                    'description' => 'Huyền thoại máy ảnh phim 35mm dễ sử dụng cho người mới lẫn người chơi lâu năm, tặng kèm dây đeo thổ cẩm.',
                    'images' => [
                        'https://images.unsplash.com/photo-1516035069371-29a1b244cc32?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1526170375885-4d8ecf77b99f?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
                [
                    'title' => 'Máy ảnh phim du lịch Olympus Mju Compact Retro gọn nhẹ',
                    'brand_name' => 'Olympus',
                    'price' => 1550000,
                    'condition' => 'LIKE_NEW',
                    'size' => 'Compact 35mm',
                    'color' => 'Đen Nhám',
                    'material' => 'Nhựa ABS Cao Cấp',
                    'era' => '1990s',
                    'defect_info' => 'Vỏ ngoài đẹp trên 92%, đèn flash đánh đều, lên phim tự động mượt mà.',
                    'description' => 'Máy ảnh point-and-shoot nhỏ gọn bỏ túi, lấy nét tự động nhanh và cho nước ảnh phim hoài cổ cực nét.',
                    'images' => [
                        'https://images.unsplash.com/photo-1526170375885-4d8ecf77b99f?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1502920917128-1aa500764cbd?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
                [
                    'title' => 'Máy ảnh phim Pentax K1000 cơ hoàn toàn kèm dây da Vintage',
                    'brand_name' => 'Pentax Japan',
                    'price' => 1720000,
                    'condition' => 'VINTAGE_WORN',
                    'size' => '35mm SLR',
                    'color' => 'Bạc Cổ Điển',
                    'material' => 'Kim Loại Nguyên Khối',
                    'era' => '1970s',
                    'defect_info' => 'Lộ đồng nhẹ ở viền gù máy rất đẹp, view ngắm sáng rõ, cơ tốc nhảy chuẩn.',
                    'description' => 'Chiếc máy cơ bền bỉ nổi tiếng không phụ thuộc pin để chụp, cảm giác lên cò và bấm màn trập cực kỳ đã tay.',
                    'images' => [
                        'https://images.unsplash.com/photo-1502920917128-1aa500764cbd?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1516035069371-29a1b244cc32?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
            ];
        }

        // 13. Phụ kiện / Kính mát / Mũ nón / Thắt lưng / Khăn
        if (Str::contains($haystack, ['phu kien', 'accessor', 'kinh', 'mu ', 'non', 'hat', 'belt', 'that lung', 'khan', 'trang suc'])) {
            return [
                [
                    'title' => 'Kính mát gọng đồi mồi Vintage mắt trà chống tia UV',
                    'brand_name' => 'Ray-Ban Vintage',
                    'price' => 420000,
                    'condition' => 'LIKE_NEW',
                    'size' => '50-20-145',
                    'color' => 'Nâu Đồi Mồi',
                    'material' => 'Acetate Cao Cấp',
                    'era' => '1990s',
                    'defect_info' => 'Tròng kính trong không trầy, bản lề chắc chắn, kèm hộp da bảo quản.',
                    'description' => 'Kính mát dáng tròn cổ điển phù hợp nhiều khuôn mặt, tròng nâu trà dịu mắt khi di chuyển ngoài trời.',
                    'images' => [
                        'https://images.unsplash.com/photo-1511499767150-a48a237f0083?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1521369909029-2afed882baee?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
                [
                    'title' => 'Mũ lưỡi trai Vintage Ralph Lauren màu xanh rêu thêu chữ cổ điển',
                    'brand_name' => 'Polo Ralph Lauren',
                    'price' => 260000,
                    'condition' => 'GOOD',
                    'size' => 'Freesize',
                    'color' => 'Xanh Rêu Wash',
                    'material' => 'Cotton Twill Mềm',
                    'era' => '2000s',
                    'defect_info' => 'Vải phai nhẹ tự nhiên kiểu wash, khóa đồng phía sau còn đẹp.',
                    'description' => 'Mũ lưỡi trai dáng mềm ôm đầu, màu xanh rêu dễ phối với áo thun và quần jeans phong cách dạo phố.',
                    'images' => [
                        'https://images.unsplash.com/photo-1521369909029-2afed882baee?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1509631179647-0177331693ae?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
                [
                    'title' => 'Khăn choàng len Cashmere kẻ caro Vintage ấm áp mùa đông',
                    'brand_name' => 'Johnston Vintage',
                    'price' => 310000,
                    'condition' => 'LIKE_NEW',
                    'size' => '180x32cm',
                    'color' => 'Caro Be Đỏ Đô',
                    'material' => 'Len Lông Cừu Mềm',
                    'era' => '1990s',
                    'defect_info' => 'Tua rua đầy đủ, đã giặt hấp thơm sạch, không xù hay rách.',
                    'description' => 'Khăn choàng họa tiết kẻ tartan kinh điển, chất len mềm mịn giữ ấm cổ tuyệt vời trong những ngày lạnh.',
                    'images' => [
                        'https://images.unsplash.com/photo-1509631179647-0177331693ae?auto=format&fit=crop&w=900&q=80',
                        'https://images.unsplash.com/photo-1511499767150-a48a237f0083?auto=format&fit=crop&w=900&q=80',
                    ],
                ],
            ];
        }

        // 14. Mẫu tổng quát theo đúng tên danh mục hiện có
        return [
            [
                'title' => $categoryName . ' Vintage tuyển chọn 90s phong cách cổ điển',
                'brand_name' => 'izithrift Curated',
                'price' => 350000,
                'condition' => 'GOOD',
                'size' => 'M',
                'color' => 'Kem Vintage',
                'material' => 'Cotton Tự Nhiên',
                'era' => '1990s',
                'defect_info' => 'Có dấu hiệu sử dụng nhẹ theo thời gian, tổng thể sạch đẹp và chắc chắn.',
                'description' => 'Sản phẩm thuộc danh mục ' . $categoryName . ' được tuyển chọn kỹ lưỡng, giữ trọn nét đẹp hoài cổ và dễ phối đồ hằng ngày.',
                'images' => [
                    'https://images.unsplash.com/photo-1489987707025-afc232f7ea0f?auto=format&fit=crop&w=900&q=80',
                    'https://images.unsplash.com/photo-1558769132-cb1aea458c5e?auto=format&fit=crop&w=900&q=80',
                ],
            ],
            [
                'title' => $categoryName . ' Retro phom rộng tông nâu ấm thủ công',
                'brand_name' => 'Retro Archive',
                'price' => 520000,
                'condition' => 'LIKE_NEW',
                'size' => 'L',
                'color' => 'Nâu Đất',
                'material' => 'Chất Liệu Cao Cấp',
                'era' => '2000s',
                'defect_info' => 'Độ mới trên 93%, không lỗi rách hay phai màu loang lổ.',
                'description' => 'Thiết kế ' . $categoryName . ' mang sắc nâu ấm áp đặc trưng của thời trang secondhand tuyển chọn, phù hợp đi chơi và chụp ảnh.',
                'images' => [
                    'https://images.unsplash.com/photo-1558769132-cb1aea458c5e?auto=format&fit=crop&w=900&q=80',
                    'https://images.unsplash.com/photo-1490481651871-ab68de25d43d?auto=format&fit=crop&w=900&q=80',
                ],
            ],
            [
                'title' => $categoryName . ' phiên bản sưu tầm 2hand hiếm tông xanh rêu',
                'brand_name' => 'Heritage Thrift',
                'price' => 740000,
                'condition' => 'VINTAGE_WORN',
                'size' => 'Freesize',
                'color' => 'Xanh Rêu Trầm',
                'material' => 'Chất Liệu Bền Bỉ',
                'era' => '1990s',
                'defect_info' => 'Lên màu vintage tự nhiên ở các đường viền, kết cấu nguyên vẹn.',
                'description' => 'Món đồ ' . $categoryName . ' độc bản chỉ có 1 chiếc duy nhất trên kệ, được kiểm tra chất lượng và vệ sinh sạch sẽ trước khi lên kệ.',
                'images' => [
                    'https://images.unsplash.com/photo-1490481651871-ab68de25d43d?auto=format&fit=crop&w=900&q=80',
                    'https://images.unsplash.com/photo-1489987707025-afc232f7ea0f?auto=format&fit=crop&w=900&q=80',
                ],
            ],
        ];
    }
}
