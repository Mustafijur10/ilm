<?php

namespace Database\Seeders;

use App\Models\Banner;
use App\Models\ContentItem;
use App\Models\Page;
use Illuminate\Database\Seeder;

/** The first texts of the website. Running it again never changes what staff wrote. */
class ContentSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->pages() as $slug => $page) {
            Page::firstOrCreate(['slug' => $slug], [
                'kind' => $page['kind'],
                'in_footer' => false,
                'live' => $this->content($page),
                'published_at' => now(),
            ]);
        }

        foreach ($this->items() as $kind => $rows) {
            if (ContentItem::where('kind', $kind)->exists()) {
                continue;
            }

            foreach ($rows as $sort => [$group, $texts, $visible]) {
                ContentItem::create([
                    'kind' => $kind, 'group' => $group, 'sort' => $sort, 'is_visible' => $visible,
                    'content' => array_map($this->both(...), $texts),
                ]);
            }
        }

        if (Banner::query()->doesntExist()) {
            foreach ($this->banners() as $sort => $banner) {
                Banner::create([
                    ...$banner, 'placement' => 'home', 'is_live' => true, 'sort' => $sort,
                    'content' => array_map($this->both(...), $banner['content']),
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $page
     * @return array<string, mixed>
     */
    private function content(array $page): array
    {
        return [
            'title' => $this->both($page['title']),
            'intro' => $this->both($page['intro']),
            'meta_title' => $this->both($page['meta_title'] ?? [null, null]),
            'meta_description' => $this->both($page['meta'] ?? [null, null]),
            'share_image' => null,
            'sections' => array_map(fn (array $section): array => [
                'block' => $section[0],
                'visible' => true,
                'title' => $this->both($section[1]),
                'text' => $this->both($section[2] ?? [null, null]),
            ], $page['sections'] ?? []),
        ];
    }

    /**
     * @param  array{string|null, string|null}  $texts
     * @return array{en: string|null, bn: string|null}
     */
    private function both(array $texts): array
    {
        return ['en' => $texts[0], 'bn' => $texts[1]];
    }

    /** @return array<string, array<string, mixed>> */
    private function pages(): array
    {
        return [
            'home' => [
                'kind' => Page::BUILT_IN,
                'title' => ['Safe tutor. Fair fee. Guaranteed replacement.', 'নিরাপদ শিক্ষক। ন্যায্য ফি। বদলির নিশ্চয়তা।'],
                'intro' => [null, null],
                'meta_title' => ['Verified home tutors in Dhaka and online classes', 'ঢাকায় যাচাই করা গৃহশিক্ষক ও অনলাইন ক্লাস'],
                'meta' => [
                    'Verified, safe home tutors in Dhaka and online classes for Bangladeshi families worldwide.',
                    'ঢাকায় যাচাই করা নিরাপদ গৃহশিক্ষক, আর প্রবাসী বাংলাদেশি পরিবারের জন্য অনলাইন ক্লাস।',
                ],
                'sections' => [
                    ['carousel', ['Banners', 'ব্যানার']],
                    ['numbers', ['Key numbers', 'মূল সংখ্যা']],
                    ['categories', ['Beneficial knowledge only', 'শুধু উপকারী জ্ঞান']],
                    ['steps', ['From requirement to first class in days', 'চাহিদা থেকে প্রথম ক্লাস, কয়েক দিনেই']],
                    ['compare', ['We sell trust, not listings', 'আমরা বিশ্বাস দিই, শুধু তালিকা নয়'], [
                        'Every tutor is verified, every placement is followed up, and every fee is fair and disclosed in advance.',
                        'প্রত্যেক শিক্ষক যাচাই করা, প্রতিটি টিউশনের খোঁজ রাখা হয়, আর প্রতিটি ফি ন্যায্য ও আগেই জানানো।',
                    ]],
                    ['areas', ['Opening Dhaka area by area', 'ঢাকায় এলাকা ধরে ধরে শুরু'], [
                        'We open an area only when enough verified tutors are ready there. Not live yet? Join the waitlist: the most-requested area opens next.',
                        'যথেষ্ট যাচাই করা শিক্ষক প্রস্তুত হলেই আমরা একটি এলাকা চালু করি। এখনো চালু হয়নি? অপেক্ষার তালিকায় নাম দিন: যে এলাকার চাহিদা বেশি, সেটি আগে চালু হবে।',
                    ]],
                    ['academy', ['Bangladeshi family abroad? Classes in your time zone.', 'প্রবাসে আছেন? আপনার সময়েই ক্লাস।'], [
                        'Online Quran, Arabic, Bangla and school tutors, scheduled, attended and reported every month.',
                        'অনলাইনে কুরআন, আরবি, বাংলা ও স্কুলের পড়া। রুটিন, উপস্থিতি আর মাসিক রিপোর্টসহ।',
                    ]],
                    ['join', ['Teach with ILM. Pay only after you’re paid.', 'ILM-এ পড়ান। বেতন পাওয়ার পরেই ফি দিন।'], [
                        'No fee to apply, no advance fees. A one-time platform fee from your first month’s salary, and later raises carry no extra fee.',
                        'আবেদনে ফি নেই, অগ্রিম ফি নেই। শুধু প্রথম মাসের বেতন থেকে একবার ফি। পরে বেতন বাড়লেও বাড়তি ফি নেই।',
                    ]],
                ],
            ],
            'about' => [
                'kind' => Page::BUILT_IN,
                'title' => ['Building the most trusted way to find a tutor in Bangladesh', 'বাংলাদেশে শিক্ষক খোঁজার সবচেয়ে বিশ্বস্ত পথ গড়ছি'],
                'intro' => [
                    'Guardians were hiring through chaotic Facebook groups. Tutors were losing half their first salary to agencies, and some paid advance fees for jobs that never came. We started ILM so that both sides could trust the process again.',
                    'অভিভাবকেরা এলোমেলো ফেসবুক গ্রুপ থেকে শিক্ষক নিচ্ছিলেন। শিক্ষকেরা প্রথম বেতনের অর্ধেক এজেন্সিকে দিচ্ছিলেন, কেউ কেউ অগ্রিম টাকা দিয়েও কাজ পাননি। দুই পক্ষই যেন আবার ভরসা পায়, তাই ILM শুরু করেছি।',
                ],
                'meta_title' => ['About us', 'আমাদের সম্পর্কে'],
                'meta' => ['Why we started ILM, what we stand for, and how we keep families and tutors safe.', 'কেন ILM শুরু করেছি, আমাদের মূল্যবোধ, আর পরিবার ও শিক্ষকদের কীভাবে নিরাপদ রাখি।'],
                'sections' => [
                    ['numbers', ['Key numbers', 'মূল সংখ্যা']],
                    ['story', ['Private tuition is everywhere. Trust is not.', 'টিউশন সবখানে আছে। ভরসা নেই।'], [
                        "Almost every school student in Bangladesh takes private tuition, yet finding a good, safe tutor is still slow and risky. Mothers worry about who is coming into the home, especially for daughters. Tutors lose most of their first salary to agents, face late payments and sometimes lose jobs without pay.\n\nILM fixes this with verification on both sides, fees that are fair and shown upfront, and real follow-up after every placement, so a good match stays a good match.",
                        "বাংলাদেশের প্রায় সব শিক্ষার্থীই প্রাইভেট পড়ে, তবু ভালো ও নিরাপদ শিক্ষক খুঁজে পাওয়া এখনো সময়সাপেক্ষ ও ঝুঁকির। বাসায় কে আসছেন তা নিয়ে মায়েরা চিন্তায় থাকেন, বিশেষ করে মেয়েদের বেলায়। শিক্ষকেরা প্রথম বেতনের বড় অংশ দালালকে দেন, বেতন পান দেরিতে, কখনো বেতন ছাড়াই কাজ হারান।\n\nILM এর সমাধান করে দুই পক্ষের যাচাই, আগেই জানানো ন্যায্য ফি আর প্রতিটি টিউশনের পরে নিয়মিত খোঁজ দিয়ে, যাতে ভালো মিল ভালোই থাকে।",
                    ]],
                    ['mission', ['Why we are here', 'আমরা কেন আছি']],
                    ['values', ['What we stand for', 'আমাদের মূল্যবোধ'], [
                        'Six principles behind every rule on the platform, for guardians, tutors and our own team.',
                        'প্ল্যাটফর্মের প্রতিটি নিয়মের পেছনে ছয়টি নীতি: অভিভাবক, শিক্ষক ও আমাদের নিজেদের দলের জন্য।',
                    ]],
                    ['levels', ['Five levels of verification', 'যাচাইয়ের পাঁচ ধাপ']],
                    ['journey', ['From three areas to all of Dhaka', 'তিন এলাকা থেকে পুরো ঢাকায়']],
                    ['team', ['People behind ILM', 'ILM-এর মানুষেরা']],
                    ['partner', ['Partner with us', 'আমাদের সঙ্গে কাজ করুন'], [
                        'Schools, madrasas, coaching centres and apartment communities: let’s bring verified tutors to your families.',
                        'স্কুল, মাদ্রাসা, কোচিং সেন্টার ও আবাসিক সমিতি: আসুন, আপনাদের পরিবারগুলোর কাছে যাচাই করা শিক্ষক পৌঁছে দিই।',
                    ]],
                ],
            ],
            'pricing' => [
                'kind' => Page::BUILT_IN,
                'title' => ['Fair, simple and shown upfront', 'ন্যায্য, সহজ আর আগেই জানানো'],
                'intro' => [
                    'Guardians post for free. Tutors pay once, only after their first month’s salary. Families abroad pay a simple monthly plan.',
                    'অভিভাবক বিনা খরচে চাহিদা দেন। শিক্ষক একবারই ফি দেন, প্রথম মাসের বেতন পাওয়ার পরে। প্রবাসী পরিবারের জন্য সহজ মাসিক প্ল্যান।',
                ],
                'meta_title' => ['Pricing and questions', 'ফি ও সাধারণ প্রশ্ন'],
                'meta' => ['What ILM costs guardians, tutors and families abroad, with a fee calculator and answers.', 'অভিভাবক, শিক্ষক ও প্রবাসী পরিবারের খরচ, ফি হিসাবের ক্যালকুলেটর ও প্রশ্নের উত্তর।'],
                'sections' => [
                    ['promises', ['Our promises', 'আমাদের কথা']],
                    ['faq', ['Questions about fees', 'ফি নিয়ে প্রশ্ন'], ['Still unsure? Our team answers within one working day.', 'এখনো নিশ্চিত নন? আমাদের দল এক কর্মদিবসের মধ্যে উত্তর দেয়।']],
                    ['start', ['Ready to start?', 'শুরু করবেন?'], [
                        'Post your requirement for free, or join as a tutor. You only pay after you’re paid.',
                        'বিনা খরচে চাহিদা দিন, অথবা শিক্ষক হিসেবে যোগ দিন। বেতন পাওয়ার পরেই ফি।',
                    ]],
                ],
            ],
            'contact' => [
                'kind' => Page::BUILT_IN,
                'title' => ['Contact us', 'যোগাযোগ'],
                'intro' => [
                    'We reply within one working day. For a safety concern, use the safety line or send a report: those are answered first.',
                    'আমরা এক কর্মদিবসের মধ্যে উত্তর দিই। নিরাপত্তার বিষয়ে সেফটি লাইনে কল করুন বা অভিযোগ পাঠান: সেগুলোর উত্তর আগে দেওয়া হয়।',
                ],
                'meta' => ['Call, message or write to ILM. We reply within one working day.', 'ILM-কে কল করুন বা লিখুন। এক কর্মদিবসের মধ্যে উত্তর পাবেন।'],
            ],
            'privacy' => [
                'kind' => Page::POLICY,
                'title' => ['Privacy policy', 'গোপনীয়তা নীতি'],
                'intro' => [
                    'We collect only what we need to match learners with safe, verified tutors, and we never sell personal data.',
                    'শিক্ষার্থীর জন্য নিরাপদ, যাচাই করা শিক্ষক মেলাতে যতটুকু লাগে, আমরা ততটুকুই নিই। ব্যক্তিগত তথ্য কখনো বিক্রি করি না।',
                ],
                'sections' => [
                    [null, ['Information we collect', 'আমরা কী তথ্য নিই'], [
                        'Name, mobile number, area and sub-area, tuition requirements, and for tutors: education details, NID and a selfie for verification. Payment records are kept for accounting.',
                        'নাম, মোবাইল নম্বর, এলাকা, টিউশনের চাহিদা। শিক্ষকের ক্ষেত্রে: শিক্ষাগত তথ্য, যাচাইয়ের জন্য এনআইডি ও সেলফি। হিসাবের জন্য পেমেন্টের তথ্য রাখা হয়।',
                    ]],
                    [null, ['Children’s information', 'শিশুদের তথ্য'], [
                        'Student details are entered by a guardian. For home tuition we store only the class, curriculum and subjects. For online classes we also need the student’s name, which only the teacher and our staff see.',
                        'শিক্ষার্থীর তথ্য অভিভাবক দেন। হোম টিউশনের জন্য আমরা শুধু শ্রেণি, কারিকুলাম ও বিষয় রাখি। অনলাইন ক্লাসের জন্য শিক্ষার্থীর নামও লাগে, যা শুধু শিক্ষক ও আমাদের কর্মীরা দেখেন।',
                    ]],
                    [null, ['ID documents', 'পরিচয়পত্র'], [
                        'NID numbers and documents are never shown on profiles. They are stored privately and opened only by verification staff through time-limited links.',
                        'এনআইডি নম্বর ও কাগজপত্র কখনো প্রোফাইলে দেখানো হয় না। এগুলো আলাদাভাবে সুরক্ষিত থাকে, শুধু যাচাইকারী কর্মীরা অল্প সময়ের লিংকে খুলতে পারেন।',
                    ]],
                    [null, ['Contact privacy', 'ফোন নম্বরের গোপনীয়তা'], [
                        'Phone numbers are shared only after a guardian shortlists a tutor. Every reveal is logged.',
                        'অভিভাবক শিক্ষককে বাছাই করার পরেই ফোন নম্বর দেখানো হয়। কে কখন দেখলেন, তার হিসাব থাকে।',
                    ]],
                    [null, ['Private consultations', 'একান্ত পরামর্শ'], [
                        'What you write to an expert, and the expert’s notes, are stored encrypted. Our staff cannot read them. Sessions are never recorded.',
                        'বিশেষজ্ঞকে যা লেখেন এবং বিশেষজ্ঞের নোট এনক্রিপ্ট করে রাখা হয়। আমাদের কর্মীরা পড়তে পারেন না। সেশন কখনো রেকর্ড হয় না।',
                    ]],
                    [null, ['Cookies', 'কুকি'], [
                        'We use cookies to keep you logged in and to remember your language, and one that remembers for 30 days how you found us. We do not use advertising cookies.',
                        'লগ ইন ধরে রাখতে ও ভাষা মনে রাখতে আমরা কুকি ব্যবহার করি। আরেকটি কুকি ৩০ দিন মনে রাখে আপনি কীভাবে আমাদের খুঁজে পেয়েছেন। বিজ্ঞাপনের কুকি ব্যবহার করি না।',
                    ]],
                    [null, ['Your choices', 'আপনার অধিকার'], [
                        'Download a copy of your data or delete your account at any time: log in and open Notifications. You can also ask us. Records of payments, tuitions and safety reports are kept as the law requires.',
                        'যেকোনো সময় আপনার তথ্যের কপি নামাতে বা অ্যাকাউন্ট মুছতে পারেন: লগ ইন করে নোটিফিকেশন পাতায় যান। আমাদেরও বলতে পারেন। আইন অনুযায়ী পেমেন্ট, টিউশন ও নিরাপত্তা অভিযোগের রেকর্ড রাখতে হয়।',
                    ]],
                ],
            ],
            'terms' => [
                'kind' => Page::POLICY,
                'title' => ['Terms of service', 'ব্যবহারের শর্ত'],
                'intro' => ['These terms apply to guardians, tutors and families using the website.', 'ওয়েবসাইট ব্যবহারকারী অভিভাবক, শিক্ষক ও পরিবারের জন্য এই শর্ত।'],
                'sections' => [
                    [null, ['Accounts', 'অ্যাকাউন্ট'], [
                        'One account per person, verified by mobile number. Information must be true and kept up to date.',
                        'একজনের একটি অ্যাকাউন্ট, মোবাইল নম্বর দিয়ে যাচাই করা। তথ্য সত্য ও হালনাগাদ হতে হবে।',
                    ]],
                    [null, ['Platform fee', 'প্ল্যাটফর্ম ফি'], [
                        'Tutors pay a one-time fee from the first month’s salary of each confirmed tuition, within 7 days of receiving it. The fee is shown before applying.',
                        'প্রতিটি নিশ্চিত টিউশনের প্রথম মাসের বেতন থেকে শিক্ষক একবার ফি দেন, বেতন পাওয়ার ৭ দিনের মধ্যে। আবেদনের আগেই ফি দেখানো হয়।',
                    ]],
                    [null, ['No advance fees', 'অগ্রিম ফি নেই'], [
                        'We never charge to apply, per lead or in advance. Please report anyone who asks for such payments in our name.',
                        'আবেদন বা যোগাযোগের জন্য কিংবা অগ্রিম কোনো ফি আমরা নিই না। আমাদের নামে কেউ চাইলে অভিযোগ করুন।',
                    ]],
                    [null, ['Unpaid fees', 'বকেয়া ফি'], [
                        'Reminders are sent from day 25. Accounts are paused from day 45 until the fee is settled.',
                        '২৫তম দিন থেকে মনে করিয়ে দেওয়া হয়। ৪৫তম দিন থেকে ফি না দেওয়া পর্যন্ত অ্যাকাউন্ট থামানো থাকে।',
                    ]],
                    [null, ['Ending an account', 'অ্যাকাউন্ট বন্ধ'], [
                        'We may suspend accounts for false information, unsafe behaviour or avoiding the fee on a placement made through the platform.',
                        'মিথ্যা তথ্য, অনিরাপদ আচরণ বা প্ল্যাটফর্মের মাধ্যমে পাওয়া টিউশনের ফি এড়ালে আমরা অ্যাকাউন্ট বন্ধ করতে পারি।',
                    ]],
                ],
            ],
            'refund-policy' => [
                'kind' => Page::POLICY,
                'title' => ['Refund and replacement policy', 'টাকা ফেরত ও বদলির নীতি'],
                'intro' => ['Clear rules so that nobody pays for something that did not work.', 'পরিষ্কার নিয়ম, যাতে কাজ না হলে কাউকে টাকা দিতে না হয়।'],
                'sections' => [
                    [null, ['Free replacement', 'বিনা খরচে বদলি'], [
                        'If a tutor is not suitable, tell us within 30 days of the start and we arrange a replacement at no cost.',
                        'শিক্ষক উপযুক্ত না হলে শুরুর ৩০ দিনের মধ্যে জানান। আমরা বিনা খরচে বদলির ব্যবস্থা করব।',
                    ]],
                    [null, ['Tuition ends early', 'টিউশন আগে শেষ হলে'], [
                        'If tuition ends in week 1–2 through no fault of the tutor, the fee is reduced pro rata or waived.',
                        'শিক্ষকের দোষ ছাড়া প্রথম ১–২ সপ্তাহে টিউশন শেষ হলে ফি দিন হিসাবে কমানো বা মওকুফ করা হয়।',
                    ]],
                    [null, ['Guardian does not pay', 'অভিভাবক বেতন না দিলে'], [
                        'If a guardian cancels without paying the tutor, no fee is due and the tutor gets priority for the next job.',
                        'অভিভাবক বেতন না দিয়ে বাতিল করলে কোনো ফি নেই, আর পরের কাজে শিক্ষক অগ্রাধিকার পান।',
                    ]],
                    [null, ['Assisted matching', 'সহায়তা প্যাকেজ'], [
                        'Package fees are refunded in full if the shortlist is not delivered within the promised time.',
                        'কথা দেওয়া সময়ের মধ্যে শিক্ষকের তালিকা না পেলে প্যাকেজের পুরো টাকা ফেরত।',
                    ]],
                    [null, ['Online academy', 'অনলাইন একাডেমি'], [
                        'Unused classes in a cancelled month are refunded or carried to the next month.',
                        'বাতিল মাসের না হওয়া ক্লাসের টাকা ফেরত দেওয়া হয় বা পরের মাসে যোগ হয়।',
                    ]],
                ],
            ],
            'code-of-conduct' => [
                'kind' => Page::POLICY,
                'title' => ['Code of conduct', 'আচরণবিধি'],
                'intro' => ['Our standards for everyone who teaches, learns or hires through the platform.', 'যাঁরা এখানে পড়ান, শেখেন বা শিক্ষক নেন, সবার জন্য আমাদের মান।'],
                'sections' => [
                    [null, ['Beneficial subjects only', 'শুধু উপকারী বিষয়'], [
                        'We list academic, religious, language, technology and practical skills. Music, singing, dance and entertainment classes are not offered.',
                        'আমরা স্কুলের পড়া, ধর্মীয় শিক্ষা, ভাষা, প্রযুক্তি ও ব্যবহারিক দক্ষতা রাখি। গান, বাজনা, নাচ ও বিনোদনের ক্লাস নেই।',
                    ]],
                    [null, ['Modesty and safety', 'শালীনতা ও নিরাপত্তা'], [
                        'A guardian is present during the demo class. Same-gender tutors are available on request, and female tutors for girls when asked.',
                        'ডেমো ক্লাসে অভিভাবক উপস্থিত থাকেন। চাইলে একই লিঙ্গের শিক্ষক, আর মেয়েদের জন্য নারী শিক্ষক পাওয়া যায়।',
                    ]],
                    [null, ['Honesty', 'সততা'], [
                        'No fake credentials, reviews or misleading claims. Sponsored placements are always labelled.',
                        'ভুয়া সনদ, রিভিউ বা বিভ্রান্তিকর দাবি চলবে না। স্পনসর করা কিছু থাকলে সব সময় লেখা থাকে।',
                    ]],
                    [null, ['Fair dealing', 'ন্যায্য লেনদেন'], [
                        'Agreed salary, days and notice period are respected by both sides. Disputes are handled by our team within 24 hours.',
                        'ঠিক করা বেতন, দিন ও নোটিশের সময় দুই পক্ষই মানবেন। বিরোধ হলে আমাদের দল ২৪ ঘণ্টার মধ্যে দেখে।',
                    ]],
                    [null, ['Advertising', 'বিজ্ঞাপন'], [
                        'We accept ads only from education and other ethical businesses, such as books, stationery and learning tools.',
                        'আমরা শুধু শিক্ষা ও নৈতিক ব্যবসার বিজ্ঞাপন নিই, যেমন বই, খাতা-কলম ও শেখার উপকরণ।',
                    ]],
                ],
            ],
        ];
    }

    /** @return array<string, list<array{string|null, array<string, array{string, string}>, bool}>> */
    private function items(): array
    {
        return [
            'faq' => [
                ['fees', [
                    'question' => ['Is it really free for guardians?', 'অভিভাবকের জন্য কি সত্যিই বিনা খরচে?'],
                    'answer' => [
                        'Yes. Posting a requirement, browsing tutors, shortlisting and demo classes are free. Assisted matching is an optional paid service.',
                        'হ্যাঁ। চাহিদা দেওয়া, শিক্ষক দেখা, বাছাই করা ও ডেমো ক্লাস বিনা খরচে। সহায়তা প্যাকেজ চাইলে নিতে পারেন, সেটির মূল্য আছে।',
                    ],
                ], true],
                ['fees', [
                    'question' => ['When exactly does a tutor pay the fee?', 'শিক্ষক ঠিক কখন ফি দেন?'],
                    'answer' => [
                        'Only after receiving the first month’s salary from the guardian. The fee is due within 7 days of that payment and is shown on every job card before applying.',
                        'অভিভাবকের কাছ থেকে প্রথম মাসের বেতন পাওয়ার পরেই। এরপর ৭ দিনের মধ্যে দিতে হয়, আর আবেদনের আগেই প্রতিটি কাজে ফি দেখানো থাকে।',
                    ],
                ], true],
                ['fees', [
                    'question' => ['What if the tuition stops early?', 'টিউশন আগে বন্ধ হলে?'],
                    'answer' => [
                        'If it ends in week 1–2 through no fault of the tutor, the fee is reduced pro rata or waived. If the guardian does not pay, no fee is due.',
                        'শিক্ষকের দোষ ছাড়া প্রথম ১–২ সপ্তাহে শেষ হলে ফি কমানো বা মওকুফ করা হয়। অভিভাবক বেতন না দিলে কোনো ফি নেই।',
                    ],
                ], true],
                ['fees', [
                    'question' => ['How do I pay?', 'কীভাবে টাকা দেব?'],
                    'answer' => [
                        'bKash, Nagad, card or bank transfer from the “My dues” page of your account. Families abroad pay by international card.',
                        'অ্যাকাউন্টের “আমার পাওনা” পাতা থেকে বিকাশ, নগদ, কার্ড বা ব্যাংকে। প্রবাসী পরিবার আন্তর্জাতিক কার্ডে দেন।',
                    ],
                ], true],
                ['guardians', [
                    'question' => ['What if the tutor is not right for my child?', 'শিক্ষক আমার সন্তানের জন্য ঠিক না হলে?'],
                    'answer' => [
                        'Tell us within 30 days of the start and we find a replacement for free.',
                        'শুরুর ৩০ দিনের মধ্যে জানান, আমরা বিনা খরচে অন্য শিক্ষক খুঁজে দেব।',
                    ],
                ], true],
                ['guardians', [
                    'question' => ['Can I ask for a female tutor?', 'নারী শিক্ষক চাইতে পারি?'],
                    'answer' => [
                        'Yes. Choose “Female only” when posting, and only female tutors are alerted.',
                        'হ্যাঁ। চাহিদা দেওয়ার সময় “শুধু নারী” বেছে নিন, তাহলে শুধু নারী শিক্ষকেরাই জানবেন।',
                    ],
                ], true],
                ['guardians', [
                    'question' => ['Which subjects do you not offer?', 'কোন বিষয় নেই?'],
                    'answer' => [
                        'We only list beneficial knowledge and skills. Music, singing, dance and entertainment classes are not offered.',
                        'আমরা শুধু উপকারী জ্ঞান ও দক্ষতা রাখি। গান, বাজনা, নাচ ও বিনোদনের ক্লাস নেই।',
                    ],
                ], true],
            ],
            // The bracketed names stay hidden until staff fill them in.
            'team' => [
                [null, ['name' => ['Tanvir', 'তানভীর'], 'role' => ['Founder · Product and engineering', 'প্রতিষ্ঠাতা · পণ্য ও প্রকৌশল']], true],
                [null, ['name' => ['[Name]', '[নাম]'], 'role' => ['Operations lead', 'অপারেশনস প্রধান']], false],
                [null, ['name' => ['[Name]', '[নাম]'], 'role' => ['Online academy coordinator', 'অনলাইন একাডেমি সমন্বয়ক']], false],
                [null, ['name' => ['Area coordinators', 'এলাকা সমন্বয়কেরা'], 'role' => ['University students in every live area', 'প্রতিটি চালু এলাকায় বিশ্ববিদ্যালয়ের শিক্ষার্থী']], true],
            ],
            'milestone' => [
                ['planned', [
                    'date' => ['Launch', 'শুরু'], 'title' => ['Three areas', 'তিনটি এলাকা'],
                    'text' => ['Home tuition opens in Mirpur, Mohammadpur and Dhanmondi.', 'মিরপুর, মোহাম্মদপুর ও ধানমন্ডিতে হোম টিউশন শুরু।'],
                ], true],
                ['planned', [
                    'date' => ['2027', '২০২৭'], 'title' => ['Full platform', 'পূর্ণ প্ল্যাটফর্ম'],
                    'text' => ['Live classes, the online academy and consultancy open.', 'লাইভ ক্লাস, অনলাইন একাডেমি ও পরামর্শ সেবা চালু।'],
                ], true],
                ['planned', [
                    'date' => ['Next', 'এরপর'], 'title' => ['Growing', 'বেড়ে ওঠা'],
                    'text' => ['More Dhaka areas; 30+ students in the online academy.', 'ঢাকার আরও এলাকা; অনলাইন একাডেমিতে ৩০+ শিক্ষার্থী।'],
                ], true],
                ['planned', [
                    'date' => ['Later', 'পরে'], 'title' => ['All of Dhaka', 'পুরো ঢাকা'],
                    'text' => ['Every Dhaka area live. Chattogram planned next.', 'ঢাকার সব এলাকা চালু। এরপর চট্টগ্রাম।'],
                ], true],
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function banners(): array
    {
        return [
            [
                'form' => 'search', 'primary_link' => '/tutors', 'secondary_link' => '/post-requirement', 'overlay' => '#0f4d47',
                'content' => [
                    'badge' => ['Verified tutor marketplace · Dhaka and worldwide', 'যাচাই করা শিক্ষকের বাজার · ঢাকা ও বিশ্বজুড়ে'],
                    'title' => ['Safe tutor. Fair fee.', 'নিরাপদ শিক্ষক। ন্যায্য ফি।'],
                    'highlight' => ['Guaranteed replacement.', 'বদলির নিশ্চয়তা।'],
                    'text' => [
                        'Verified home tutors for school, Quran and beneficial skills in Dhaka, plus online classes for Bangladeshi families abroad.',
                        'ঢাকায় স্কুল, কুরআন ও উপকারী দক্ষতার জন্য যাচাই করা গৃহশিক্ষক। প্রবাসী পরিবারের জন্য অনলাইন ক্লাস।',
                    ],
                    'primary_label' => ['Find tutors', 'শিক্ষক খুঁজুন'],
                    'secondary_label' => ['Post a requirement', 'চাহিদা দিন'],
                ],
            ],
            [
                'form' => 'trial', 'primary_link' => '/academy', 'secondary_link' => '/academy', 'overlay' => '#163a5c',
                'content' => [
                    'badge' => ['Online academy · for families abroad', 'অনলাইন একাডেমি · প্রবাসী পরিবারের জন্য'],
                    'title' => ['Quran, Arabic and Bangla', 'কুরআন, আরবি ও বাংলা'],
                    'highlight' => ['in your time zone.', 'আপনার সময়েই।'],
                    'text' => [
                        'One-to-one live classes with verified teachers from Bangladesh. Scheduling, attendance and monthly reports included.',
                        'বাংলাদেশের যাচাই করা শিক্ষকের সঙ্গে একক লাইভ ক্লাস। রুটিন, উপস্থিতি ও মাসিক রিপোর্টসহ।',
                    ],
                    'primary_label' => ['Book a free trial class', 'ফ্রি ট্রায়াল ক্লাস নিন'],
                    'secondary_label' => ['See courses', 'কোর্স দেখুন'],
                ],
            ],
            [
                'form' => 'tutor', 'primary_link' => '/become-a-tutor', 'secondary_link' => '/pricing#tutors', 'overlay' => '#6e4a0e',
                'content' => [
                    'badge' => ['For tutors', 'শিক্ষকদের জন্য'],
                    'title' => ['Get verified tuition.', 'যাচাই করা টিউশন পান।'],
                    'highlight' => ['Pay only after you’re paid.', 'বেতন পাওয়ার পরেই ফি।'],
                    'text' => [
                        'No fee to apply, no advance fees. A one-time platform fee from your first month’s salary. Every month after is yours.',
                        'আবেদনে ফি নেই, অগ্রিম ফি নেই। শুধু প্রথম মাসের বেতন থেকে একবার ফি। পরের প্রতি মাস পুরোটাই আপনার।',
                    ],
                    'primary_label' => ['Join as a tutor', 'শিক্ষক হিসেবে যোগ দিন'],
                    'secondary_label' => ['How fees work', 'ফি কীভাবে কাজ করে'],
                ],
            ],
        ];
    }
}
