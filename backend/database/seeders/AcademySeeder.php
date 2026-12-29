<?php

namespace Database\Seeders;

use App\Models\AcademyCourse;
use App\Models\AcademyPlan;
use Illuminate\Database\Seeder;

/** The courses and plans of the design. Staff change them later, so what exists stays as it is. */
class AcademySeeder extends Seeder
{
    public function run(): void
    {
        $courses = [
            ['quran-reading', 'quran', 'Noorani Qaida & Quran reading', 'নূরানী কায়দা ও কুরআন পড়া', 'Learn letters, joining and fluent reading from the Mushaf, step by step.', 'হরফ চেনা থেকে মুসহাফ দেখে সাবলীল পড়া, ধাপে ধাপে।', 'Ages 5+', '৫ বছর থেকে'],
            ['tajweed', 'quran', 'Tajweed', 'তাজবিদ', 'Correct pronunciation and rules of recitation with a qualified teacher.', 'যোগ্য শিক্ষকের কাছে শুদ্ধ উচ্চারণ ও তিলাওয়াতের নিয়ম।', 'Ages 8+ and adults', '৮ বছর থেকে ও বড়দের জন্য'],
            ['hifz', 'quran', 'Hifz support', 'হিফজ সহায়তা', 'Daily memorisation and revision plan with progress tracking.', 'প্রতিদিনের মুখস্থ ও রিভিশনের পরিকল্পনা, অগ্রগতির হিসাবসহ।', 'Ages 7+', '৭ বছর থেকে'],
            ['arabic', 'language', 'Arabic', 'আরবি', 'Quranic and conversational Arabic, from alphabet to reading short texts.', 'কুরআনের ও কথ্য আরবি, বর্ণমালা থেকে ছোট লেখা পড়া পর্যন্ত।', 'Ages 8+ and adults', '৮ বছর থেকে ও বড়দের জন্য'],
            ['bangla', 'language', 'Bangla for kids', 'ছোটদের বাংলা', 'Reading, writing and speaking Bangla for children growing up abroad.', 'বিদেশে বেড়ে ওঠা শিশুদের বাংলা পড়া, লেখা ও বলা।', 'Ages 5–14', '৫–১৪ বছর'],
            ['school', 'school', 'Math, Science & English', 'গণিত, বিজ্ঞান ও ইংরেজি', 'Help with British, American and Gulf curricula, plus O/A level.', 'ব্রিটিশ, আমেরিকান ও উপসাগরীয় কারিকুলাম, সঙ্গে O/A লেভেল।', 'Grades 1–12', '১ম–১২শ শ্রেণি'],
        ];

        foreach ($courses as $sort => [$slug, $topic, $titleEn, $titleBn, $bodyEn, $bodyBn, $agesEn, $agesBn]) {
            AcademyCourse::firstOrCreate(['slug' => $slug], [
                'topic' => $topic, 'title_en' => $titleEn, 'title_bn' => $titleBn, 'body_en' => $bodyEn, 'body_bn' => $bodyBn,
                'ages_en' => $agesEn, 'ages_bn' => $agesBn, 'sort' => $sort,
            ]);
        }

        if (AcademyPlan::exists()) {
            return;
        }

        $report = ['Monthly progress report', 'মাসিক অগ্রগতি রিপোর্ট'];
        $teacher = ['Free teacher replacement', 'বিনা খরচে শিক্ষক বদল'];
        $plans = [
            [2, 8, '২', ['USD' => 3000, 'GBP' => 2400, 'AED' => 11000], [$report, $teacher], false],
            [3, 12, '৩', ['USD' => 4000, 'GBP' => 3200, 'AED' => 14700], [$report, $teacher, ['Parent check-in call', 'অভিভাবকের সঙ্গে ফোনে আলাপ']], true],
            [5, 20, '৫', ['USD' => 5000, 'GBP' => 4000, 'AED' => 18400], [['Best for Hifz and exam prep', 'হিফজ ও পরীক্ষার প্রস্তুতির জন্য সেরা'], $report, $teacher], false],
        ];

        foreach ($plans as $sort => [$days, $classes, $daysBn, $prices, $features, $popular]) {
            AcademyPlan::create([
                'name_en' => "{$days} days a week", 'name_bn' => "সপ্তাহে {$daysBn} দিন", 'days_per_week' => $days, 'classes' => $classes, 'minutes' => 35,
                'prices' => $prices, 'features_en' => array_column($features, 0), 'features_bn' => array_column($features, 1), 'is_popular' => $popular, 'sort' => $sort,
            ]);
        }
    }
}
