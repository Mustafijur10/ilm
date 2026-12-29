<?php

namespace Database\Seeders;

use App\Models\ConsultCategory;
use Illuminate\Database\Seeder;

/** The categories of the design. Staff change them later, so what exists stays as it is. */
class ConsultancySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['career', 'Study & career guidance', 'পড়াশোনা ও ক্যারিয়ার', 'Not sure about your subject, group, university or career? Check if you are on the right track and make a clear plan.', 'বিষয়, বিভাগ, বিশ্ববিদ্যালয় বা ক্যারিয়ার নিয়ে নিশ্চিত নন? ঠিক পথে আছেন কি না দেখুন, পরিষ্কার পরিকল্পনা করুন।', 'none', 15, false, true],
            ['mental-health', 'Mental health', 'মানসিক স্বাস্থ্য', 'Stress, anxiety, low mood, exam pressure or family worries — talk confidentially with a licensed psychologist or psychiatrist.', 'মানসিক চাপ, দুশ্চিন্তা, মন খারাপ, পরীক্ষার চাপ বা পারিবারিক সমস্যা — লাইসেন্সধারী মনোবিজ্ঞানী বা মনোরোগ বিশেষজ্ঞের সঙ্গে গোপনে কথা বলুন।', 'licence', 12, true, true],
            ['food', 'Food & nutrition', 'খাবার ও পুষ্টি', 'Healthy eating for students and families, weight management, diabetes-friendly meals and food plans for growing children.', 'শিক্ষার্থী ও পরিবারের স্বাস্থ্যকর খাবার, ওজন নিয়ন্ত্রণ, ডায়াবেটিস-উপযোগী খাবার ও বাড়ন্ত শিশুর খাবারের পরিকল্পনা।', 'degree', 15, false, true],
            ['study-abroad', 'Study abroad', 'বিদেশে পড়াশোনা', null, null, 'none', 15, false, false],
            ['business', 'Business & startups', 'ব্যবসা ও স্টার্টআপ', null, null, 'none', 15, false, false],
            ['it-careers', 'IT careers', 'আইটি ক্যারিয়ার', null, null, 'none', 15, false, false],
            ['parenting', 'Parenting & family', 'সন্তান পালন ও পরিবার', null, null, 'none', 15, false, false],
            ['islamic-guidance', 'Islamic guidance', 'ইসলামি পরামর্শ', null, null, 'reference', 10, false, false],
            ['money', 'Financial literacy', 'টাকার হিসাব শেখা', null, null, 'none', 15, false, false],
            ['productivity', 'Productivity', 'কাজে মনোযোগ', null, null, 'none', 15, false, false],
        ];

        foreach ($categories as $sort => [$slug, $nameEn, $nameBn, $bodyEn, $bodyBn, $proof, $commission, $private, $featured]) {
            ConsultCategory::firstOrCreate(['slug' => $slug], [
                'name_en' => $nameEn, 'name_bn' => $nameBn, 'body_en' => $bodyEn, 'body_bn' => $bodyBn, 'proof' => $proof,
                'commission_percent' => $commission, 'is_private' => $private, 'is_featured' => $featured, 'sort' => $sort,
            ]);
        }
    }
}
