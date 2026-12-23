<?php

namespace Database\Seeders;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderNumberSequence;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class QaSyntheticDataSeeder extends Seeder
{
    public const QA_EMAIL = 'qa-demo@orderflow.local';

    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('QaSyntheticDataSeeder may only run in the local environment.');
        }

        if (User::query()->where('email', self::QA_EMAIL)->exists()) {
            $this->command?->warn('QA synthetic account already exists. Skipping seeding to avoid duplicates.');

            return;
        }

        DB::transaction(function (): void {
            $now = CarbonImmutable::now();

            $user = User::create([
                'name' => 'مدیر فروشگاه آزمایشی',
                'email' => self::QA_EMAIL,
                'password' => 'QaDemo!2026',
            ]);

            $shop = new Shop([
                'name' => 'فروشگاه نمونه آردرفلو',
                'description' => 'فروشگاه آزمایشی جهت ارزیابی رابط کاربری و گزارش‌های تحلیلی',
            ]);
            $shop->user_id = $user->id;
            $shop->save();

            // 14 synthetic customers (12 active + 2 archived)
            $customerSpecs = [
                ['سارا محمدی', '09121010001', 'sara.mohammadi@example.local', 'تهران، خیابان ولیعصر، پلاک ۱۲۰', 'مشتری وفادار'],
                ['امیرحسین رضایی', '09121010002', 'amir.rezaei@example.local', 'اصفهان، خیابان چهارباغ، پلاک ۴۵', null],
                ['نیلوفر کریمی', '09121010003', 'niloofar.karimi@example.local', 'شیراز، بلوار زند، کوچه ۸', 'ارسال با پیک عصر'],
                ['محمدجواد حسینی', '09121010004', 'javad.hosseini@example.local', 'مشهد، بلوار سجاد، پلاک ۱۸', null],
                ['زهرا احمدی', '09121010005', 'zahra.ahmadi@example.local', 'تبریز، خیابان آبرسان، پلاک ۷۲', 'سفارش هدیه'],
                ['پویا مرادی', '09121010006', null, 'کرج، گوهردشت، خیابان سوم', null],
                ['مریم قاسمی', '09121010007', 'maryam.ghasemi@example.local', 'رشت، خیابان مطهری، پلاک ۳۱', null],
                ['علی اکبری', '09121010008', 'ali.akbari@example.local', 'تهران، سعادت‌آباد، بلوار دریا', 'تماس قبل از ارسال'],
                ['فاطمه موسوی', '09121010009', 'fatemeh.mousavi@example.local', 'قم، خیابان صفائیه، پلاک ۹', null],
                ['رضا نوری', '09121010010', 'reza.noori@example.local', 'اهواز، کیانپارس، خیابان پنجم', null],
                ['هانیه صادقی', '09121010011', null, 'تهران، پونک، خیابان اشرفی اصفهانی', null],
                ['کیانوش فرهادی', '09121010012', 'kianoosh.farhadi@example.local', 'یزد، خیابان کاشانی، پلاک ۶۴', null],
                ['بهاره شریفی (آرشیو)', '09121010013', 'bahareh.archived@example.local', 'تهران، نیاوران', 'حساب غیرفعال آزمایشی'],
                ['سینا جعفری (آرشیو)', '09121010014', null, 'شیراز، معالی‌آباد', 'آرشیوشده'],
            ];

            $customers = [];
            foreach ($customerSpecs as $index => [$name, $phone, $email, $address, $notes]) {
                $customer = new Customer([
                    'name' => $name,
                    'phone' => $phone,
                    'email' => $email,
                    'address' => $address,
                    'notes' => $notes,
                ]);
                $customer->shop_id = $shop->id;
                $customer->created_at = $now->subDays(20 - $index);
                $customer->updated_at = $now->subDays(20 - $index);
                if ($index >= 12) {
                    $customer->deleted_at = $now->subDays(2);
                }
                $customer->save();
                $customers[] = $customer;
            }

            // 18 synthetic products (12 active, 3 inactive, 3 archived)
            $productSpecs = [
                ['شال نخی بهاره', 'QA-SKU-001', 280000, 'شال نخی سبک مناسب فصل بهار و تابستان', true, false],
                ['کیف دوشی چرم مصنوعی', 'QA-SKU-002', 950000, 'کیف روزمره با بند قابل تنظیم', true, false],
                ['تیشرت پنبه ساده', 'QA-SKU-003', 420000, 'تیشرت ۱۰۰٪ پنبه با دوخت تمیز', true, false],
                ['ساعت مچی کلاسیک', 'QA-SKU-004', 2450000, 'بند چرمی قهوه‌ای و صفحه مینیمال', true, false],
                ['کفش کتانی روزمره', 'QA-SKU-005', 1890000, 'کفی طبی و زیره سبک', true, false],
                ['عینک آفتابی پولاریزه', 'QA-SKU-006', 780000, 'محافظت کامل UV400', true, false],
                ['ماگ سرامیکی دست‌ساز', 'QA-SKU-007', 240000, 'مناسب قهوه و چای، حجم ۳۲۰ میلی‌لیتر', true, false],
                ['دفترچه یادداشت چرمی', 'QA-SKU-008', 195000, 'کاغذ کرم ۸۰ گرم خط‌دار', true, false],
                ['کوله‌پشتی شهری ضدآب', 'QA-SKU-009', 1650000, 'دارای محفظه لپ‌تاپ ۱۵ اینچ', true, false],
                ['پیراهن لینن مردانه', 'QA-SKU-010', 1150000, 'خنک و مناسب استفاده روزمره', true, false],
                ['ست هدیه عطر و شمع', 'QA-SKU-011', 1380000, 'بسته‌بندی کادویی آماده', true, false],
                ['هودی دورس پاییزی', 'QA-SKU-012', 1490000, 'پارچه ضخیم با کلاه دو لایه', true, false],
                ['کلاه کپ کتان (غیرفعال)', 'QA-SKU-013', 210000, 'توقف موقت فروش', false, false],
                ['کمربند چرم طبیعی (غیرفعال)', 'QA-SKU-014', 640000, 'در انتظار شارژ مجدد', false, false],
                ['پاوربانک ۱۰ هزار (غیرفعال)', 'QA-SKU-015', 1250000, 'عدم موجودی فعلی', false, false],
                ['مانتو کتان تابستانی (آرشیو)', 'QA-SKU-016', 1720000, 'مدل فصل گذشته', true, true],
                ['چتر تاشو خودکار (آرشیو)', 'QA-SKU-017', 390000, 'آرشیوشده', true, true],
                ['بند ساعت سیلیکونی (آرشیو)', 'QA-SKU-018', 160000, 'آرشیوشده', false, true],
            ];

            $products = [];
            foreach ($productSpecs as $index => [$name, $sku, $price, $description, $isActive, $archived]) {
                $product = new Product([
                    'name' => $name,
                    'sku' => $sku,
                    'price' => $price,
                    'description' => $description,
                    'is_active' => $isActive,
                ]);
                $product->shop_id = $shop->id;
                $product->created_at = $now->subDays(25 - $index);
                $product->updated_at = $now->subDays(25 - $index);
                if ($archived) {
                    $product->deleted_at = $now->subDays(3);
                }
                $product->save();
                $products[] = $product;
            }

            $activeCustomers = array_slice($customers, 0, 12);
            $activeProducts = array_slice($products, 0, 12);

            // 50 orders distributed across the last 14 days (daysAgo: 0..13)
            $statuses = [
                OrderStatus::Delivered,
                OrderStatus::Delivered,
                OrderStatus::Delivered,
                OrderStatus::Shipped,
                OrderStatus::Processing,
                OrderStatus::Confirmed,
                OrderStatus::Pending,
                OrderStatus::Pending,
                OrderStatus::Cancelled,
            ];

            $totalOrders = 50;
            for ($i = 1; $i <= $totalOrders; $i++) {
                // Ensure every day in 0..13 has at least 3 orders
                $daysAgo = ($i - 1) % 14;
                $orderDate = $now->subDays($daysAgo)->setTime(9 + ($i % 10), ($i * 7) % 60);
                $customer = $activeCustomers[($i - 1) % count($activeCustomers)];
                $status = $statuses[($i - 1) % count($statuses)];

                // Pick 1..3 distinct active products
                $itemCount = ($i % 3) + 1;
                $selectedProducts = [];
                for ($j = 0; $j < $itemCount; $j++) {
                    $selectedProducts[] = $activeProducts[($i + $j * 3) % count($activeProducts)];
                }

                $subtotal = 0;
                $itemsData = [];
                foreach ($selectedProducts as $idx => $prod) {
                    $qty = (($i + $idx) % 3) + 1;
                    $lineTotal = $prod->price * $qty;
                    $subtotal += $lineTotal;
                    $itemsData[] = [
                        'product_id' => $prod->id,
                        'product_name' => $prod->name,
                        'product_sku' => $prod->sku,
                        'unit_price' => $prod->price,
                        'quantity' => $qty,
                        'line_total' => $lineTotal,
                    ];
                }

                $discount = ($i % 4 === 0) ? 50000 : 0;
                $total = max(0, $subtotal - $discount);

                $order = new Order([
                    'notes' => $i % 5 === 0 ? 'لطفاً پیش از ارسال با مشتری هماهنگ شود.' : null,
                ]);
                $order->shop_id = $shop->id;
                $order->customer_id = $customer->id;
                $order->order_number = sprintf('ORD-%06d', $i);
                $order->status = $status;
                $order->subtotal = $subtotal;
                $order->discount = $discount;
                $order->total = $total;
                $order->created_at = $orderDate;
                $order->updated_at = $orderDate;
                $order->save();

                foreach ($itemsData as $itemRow) {
                    $item = new OrderItem($itemRow);
                    $item->order_id = $order->id;
                    $item->created_at = $orderDate;
                    $item->updated_at = $orderDate;
                    $item->save();
                }

                if ($status !== OrderStatus::Pending) {
                    $history = new OrderStatusHistory([
                        'old_status' => OrderStatus::Pending,
                        'new_status' => $status,
                        'changed_by' => $user->id,
                        'note' => 'به‌روزرسانی وضعیت نمونه آزمایشی',
                    ]);
                    $history->order_id = $order->id;
                    $history->created_at = $orderDate->addMinutes(15);
                    $history->save();
                }
            }

            $sequence = new OrderNumberSequence(['last_number' => $totalOrders]);
            $sequence->shop_id = $shop->id;
            $sequence->save();
        });
    }
}
