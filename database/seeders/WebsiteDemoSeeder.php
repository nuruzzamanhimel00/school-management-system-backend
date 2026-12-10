<?php

namespace Database\Seeders;

use App\Models\AcademicSession;
use App\Models\AdmissionCircular;
use App\Models\GalleryAlbum;
use App\Models\NewsPost;
use App\Models\SchoolClass;
use App\Models\WebsiteSection;
use Illuminate\Database\Seeder;

/**
 * Local demo content for the public website. Safe to run again.
 */
class WebsiteDemoSeeder extends Seeder
{
    public function run(): void
    {
        $sections = [
            'home_hero' => ['Welcome to our school and college', 'আমাদের স্কুল ও কলেজে স্বাগতম', 'Learning with care from Class 1 to Class 12.', 'প্রথম থেকে দ্বাদশ শ্রেণি পর্যন্ত যত্নে শিক্ষা।'],
            'about' => ['About us', 'আমাদের সম্পর্কে', 'A demo institution used for local testing.', 'স্থানীয় পরীক্ষার জন্য একটি নমুনা প্রতিষ্ঠান।'],
            'principal_message' => ["Principal's message", 'অধ্যক্ষের বাণী', 'We welcome every learner.', 'প্রতিটি শিক্ষার্থীকে স্বাগতম।'],
            'academic_info' => ['Academics', 'একাডেমিক তথ্য', 'We follow the national curriculum.', 'আমরা জাতীয় শিক্ষাক্রম অনুসরণ করি।'],
            'admission_info' => ['Admission', 'ভর্তি', 'See the current admission circular and apply online.', 'চলমান ভর্তি বিজ্ঞপ্তি দেখে অনলাইনে আবেদন করুন।'],
            'contact' => ['Contact', 'যোগাযোগ', 'Our office is open Sunday to Thursday.', 'অফিস রবি থেকে বৃহস্পতিবার খোলা থাকে।'],
        ];

        $order = 0;

        foreach ($sections as $key => [$title, $titleBn, $content, $contentBn]) {
            WebsiteSection::query()->firstOrCreate(['key' => $key], [
                'title' => $title, 'title_bn' => $titleBn, 'content' => $content, 'content_bn' => $contentBn,
                'sort_order' => $order++, 'is_active' => true,
            ]);
        }

        $news = [
            'annual-sports-announced' => ['Annual sports announced', 'বার্ষিক ক্রীড়া প্রতিযোগিতার ঘোষণা'],
            'science-fair-results' => ['Science fair results', 'বিজ্ঞান মেলার ফলাফল'],
        ];

        foreach ($news as $slug => [$title, $titleBn]) {
            NewsPost::query()->withTrashed()->firstOrCreate(['slug' => $slug], [
                'title' => $title, 'title_bn' => $titleBn,
                'body' => 'Demo news text for local testing.', 'body_bn' => 'স্থানীয় পরীক্ষার জন্য নমুনা সংবাদ।',
                'is_published' => true, 'published_at' => now(),
            ]);
        }

        GalleryAlbum::query()->firstOrCreate(['title' => 'Campus'], ['title_bn' => 'ক্যাম্পাস', 'is_published' => true]);

        $session = AcademicSession::query()->where('is_current', true)->first();
        $classes = SchoolClass::query()->where('is_active', true)->orderBy('sort_order')->limit(5)->pluck('id');

        if ($session === null || $classes->isEmpty() || AdmissionCircular::query()->exists()) {
            return;
        }

        $circular = AdmissionCircular::query()->create([
            'academic_session_id' => $session->id,
            'title' => 'Admission open',
            'title_bn' => 'ভর্তি চলছে',
            'description' => 'Online applications are accepted for the listed classes.',
            'description_bn' => 'তালিকাভুক্ত শ্রেণিগুলোতে অনলাইনে আবেদন নেওয়া হচ্ছে।',
            'start_date' => now()->subDay()->toDateString(),
            'end_date' => now()->addMonths(2)->toDateString(),
            'is_active' => true,
        ]);

        $circular->classes()->sync($classes->mapWithKeys(fn ($id): array => [(int) $id => ['seats' => 40]])->all());
    }
}
