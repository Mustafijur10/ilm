<?php

namespace Database\Seeders;

use App\Models\Area;
use App\Models\Category;
use App\Models\ClassLevel;
use App\Models\Curriculum;
use App\Models\FeeSlab;
use App\Models\Package;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Starting data. Running it again adds what is missing and never undoes admin's changes. */
class CatalogSeeder extends Seeder
{
    private const array AREAS = [
        ['Dhaka', 'ঢাকা', [
            ['Mirpur', 'মিরপুর', [
                ['Mirpur 1', 'মিরপুর ১'], ['Mirpur 2', 'মিরপুর ২'], ['Mirpur 10', 'মিরপুর ১০'],
                ['Mirpur 11', 'মিরপুর ১১'], ['Mirpur 12', 'মিরপুর ১২'], ['Kazipara', 'কাজীপাড়া'],
                ['Shewrapara', 'শেওড়াপাড়া'], ['Pallabi', 'পল্লবী'],
            ]],
            ['Mohammadpur', 'মোহাম্মদপুর'], ['Dhanmondi', 'ধানমন্ডি'], ['Uttara', 'উত্তরা'],
            ['Bashundhara', 'বসুন্ধরা'], ['Gulshan', 'গুলশান'], ['Banani', 'বনানী'],
        ]],
        ['Chattogram', 'চট্টগ্রাম'],
    ];

    /** Name, Bangla name, status, mode, credentials, Bangla credentials, subcategories with skills. */
    private const array CATEGORIES = [
        ['Academic & school', 'একাডেমিক ও স্কুল', 'live', 'both', 'Student ID or certificate', 'স্টুডেন্ট আইডি বা সনদ', [
            ['School subjects', 'স্কুলের বিষয়', [
                ['All subjects', 'সব বিষয়'], ['Bangla', 'বাংলা'], ['English', 'ইংরেজি'], ['Mathematics', 'গণিত'],
                ['General Science', 'সাধারণ বিজ্ঞান'], ['ICT', 'আইসিটি'],
            ]],
            ['SSC & HSC', 'এসএসসি ও এইচএসসি', [
                ['Physics', 'পদার্থবিজ্ঞান'], ['Chemistry', 'রসায়ন'], ['Biology', 'জীববিজ্ঞান'],
                ['Higher Math', 'উচ্চতর গণিত'], ['Accounting', 'হিসাববিজ্ঞান'], ['Economics', 'অর্থনীতি'],
            ]],
            ['Admission preparation', 'ভর্তি প্রস্তুতি', [
                ['University admission', 'বিশ্ববিদ্যালয় ভর্তি'], ['Medical admission', 'মেডিকেল ভর্তি'],
            ]],
        ]],
        ['Quran & Islamic studies', 'কুরআন ও ইসলাম শিক্ষা', 'live', 'both', 'Madrasa certificate or recitation test', 'মাদ্রাসার সনদ বা তিলাওয়াত পরীক্ষা', [
            ['Quran', 'কুরআন', [
                ['Qaida', 'কায়দা'], ['Quran reading', 'কুরআন তিলাওয়াত'], ['Tajweed', 'তাজবিদ'], ['Hifz', 'হিফজ'],
            ]],
            ['Islamic studies', 'ইসলাম শিক্ষা', [['Arabic', 'আরবি'], ['Basic Islamic studies', 'ইসলামের মৌলিক শিক্ষা']]],
        ]],
        ['Languages', 'ভাষা', 'live', 'both', 'Test score or sample class', 'পরীক্ষার স্কোর বা নমুনা ক্লাস', [
            ['English language', 'ইংরেজি ভাষা', [['Spoken English', 'স্পোকেন ইংলিশ'], ['IELTS', 'আইইএলটিএস']]],
        ]],
        ['Computer & technology', 'কম্পিউটার ও প্রযুক্তি', 'live', 'online', 'Portfolio or skill test', 'পোর্টফোলিও বা দক্ষতা পরীক্ষা', [
            ['Computer skills', 'কম্পিউটার দক্ষতা', [
                ['Computer basics', 'কম্পিউটারের প্রাথমিক শিক্ষা'], ['Programming', 'প্রোগ্রামিং'], ['Web development', 'ওয়েব ডেভেলপমেন্ট'],
            ]],
        ]],
        ['Career & professional skills', 'ক্যারিয়ার ও পেশাগত দক্ষতা', 'live', 'online', 'Work experience', 'কাজের অভিজ্ঞতা', [
            ['Professional skills', 'পেশাগত দক্ষতা', [['Freelancing', 'ফ্রিল্যান্সিং'], ['CV writing', 'সিভি লেখা']]],
        ]],
        ['Martial arts & self-defense', 'মার্শাল আর্ট ও আত্মরক্ষা', 'review', 'home', 'Federation certificate', 'ফেডারেশনের সনদ', []],
        ['Sports & fitness', 'খেলাধুলা ও ফিটনেস', 'off', 'home', 'Coaching certificate', 'কোচিং সনদ', []],
        ['Competitive exams', 'প্রতিযোগিতামূলক পরীক্ষা', 'off', 'online', 'Exam result', 'পরীক্ষার ফল', []],
        ['Cooking, handicrafts & tailoring', 'রান্না, হস্তশিল্প ও সেলাই', 'off', 'both', 'Sample work', 'কাজের নমুনা', []],
    ];

    private const array CURRICULA = [
        ['NCTB Bangla version', 'এনসিটিবি বাংলা ভার্সন'], ['NCTB English version', 'এনসিটিবি ইংরেজি ভার্সন'],
        ['English medium', 'ইংরেজি মাধ্যম'], ['Alia madrasa', 'আলিয়া মাদ্রাসা'], ['Qawmi madrasa', 'কওমি মাদ্রাসা'],
    ];

    private const array PACKAGES = [
        ['matching-basic', 'matching', 'Assisted matching · Basic', 'শিক্ষক বাছাই সেবা · বেসিক', 29900, 'BDT', null],
        ['matching-plus', 'matching', 'Assisted matching · Plus', 'শিক্ষক বাছাই সেবা · প্লাস', 49900, 'BDT', null],
        ['matching-care', 'matching', 'Assisted matching · Care', 'শিক্ষক বাছাই সেবা · কেয়ার', 79900, 'BDT', null],
        ['academy-2-days', 'academy', 'Academy · 2 days a week', 'একাডেমি · সপ্তাহে ২ দিন', 360000, 'BDT', 8],
        ['academy-3-days', 'academy', 'Academy · 3 days a week', 'একাডেমি · সপ্তাহে ৩ দিন', 480000, 'BDT', 12],
        ['academy-5-days', 'academy', 'Academy · 5 days a week', 'একাডেমি · সপ্তাহে ৫ দিন', 600000, 'BDT', 20],
    ];

    public function run(): void
    {
        $this->areas(self::AREAS, null);
        $this->categories();

        $levels = [['Pre-school', 'প্রাক-প্রাথমিক']];
        foreach (range(1, 12) as $class) {
            $levels[] = ["Class {$class}", 'শ্রেণি '.strtr((string) $class, array_combine(range(0, 9), mb_str_split('০১২৩৪৫৬৭৮৯')))];
        }
        $levels[] = ['Admission', 'ভর্তি পরীক্ষা'];
        $levels[] = ['Adult', 'প্রাপ্তবয়স্ক'];

        foreach ([ClassLevel::class => $levels, Curriculum::class => self::CURRICULA] as $model => $rows) {
            foreach ($rows as $sort => [$en, $bn]) {
                $model::firstOrCreate(['slug' => Str::slug($en)], ['name_en' => $en, 'name_bn' => $bn, 'sort' => $sort]);
            }
        }

        if (FeeSlab::doesntExist()) {
            FeeSlab::create(['up_to_minor' => 5_000_00, 'rate_percent' => 30]);
            FeeSlab::create(['up_to_minor' => 10_000_00, 'rate_percent' => 25]);
            FeeSlab::create(['up_to_minor' => null, 'rate_percent' => 20, 'cap_minor' => 4_000_00]);
        }

        foreach (self::PACKAGES as $sort => [$slug, $group, $en, $bn, $price, $currency, $classes]) {
            Package::firstOrCreate(['slug' => $slug], [
                'group' => $group, 'name_en' => $en, 'name_bn' => $bn, 'price_minor' => $price,
                'currency' => $currency, 'classes_per_month' => $classes, 'sort' => $sort,
            ]);
        }
    }

    /** @param list<array<int, mixed>> $rows */
    private function areas(array $rows, ?Area $parent): void
    {
        foreach ($rows as $sort => $row) {
            $area = Area::firstOrCreate(['slug' => Str::slug($row[0])], [
                'parent_id' => $parent?->id,
                'kind' => Area::CHILD_KIND[$parent->kind ?? ''],
                'name_en' => $row[0],
                'name_bn' => $row[1],
                'sort' => $sort,
            ]);
            $this->areas($row[2] ?? [], $area);
        }
    }

    private function categories(): void
    {
        foreach (self::CATEGORIES as $sort => [$en, $bn, $status, $mode, $credentials, $credentialsBn, $subs]) {
            $common = ['status' => $status, 'mode' => $mode];
            $category = $this->category($en, $bn, null, 'category', $sort, [
                ...$common, 'credentials_en' => $credentials, 'credentials_bn' => $credentialsBn,
            ]);

            foreach ($subs as $subSort => [$subEn, $subBn, $skills]) {
                $sub = $this->category($subEn, $subBn, $category, 'subcategory', $subSort, $common);

                foreach ($skills as $skillSort => [$skillEn, $skillBn]) {
                    $this->category($skillEn, $skillBn, $sub, Category::SKILL, $skillSort, $common);
                }
            }
        }
    }

    /** @param array<string, string> $extra */
    private function category(string $en, string $bn, ?Category $parent, string $kind, int $sort, array $extra): Category
    {
        return Category::firstOrCreate(
            ['slug' => Str::slug($en)],
            ['parent_id' => $parent?->id, 'kind' => $kind, 'name_en' => $en, 'name_bn' => $bn, 'sort' => $sort, ...$extra],
        );
    }
}
