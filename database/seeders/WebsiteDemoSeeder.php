<?php

namespace Database\Seeders;

use App\Enums\CmsContentType;
use App\Models\AcademicSession;
use App\Models\AdmissionCircular;
use App\Models\CmsPage;
use App\Models\CmsPageContent;
use App\Models\GalleryAlbum;
use App\Models\GalleryPhoto;
use App\Models\NewsPost;
use App\Models\Notice;
use App\Models\SchoolClass;
use App\Models\SchoolEvent;
use App\Models\User;
use App\Models\WebsiteSection;
use App\Services\Cms\CmsDefaultsLoader;
use App\Services\Cms\CmsSeedService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Spatie\MediaLibrary\HasMedia;

/**
 * Rich, idempotent demo content for the public website (bilingual en + bn). Safe to run repeatedly:
 * uses updateOrCreate() and only attaches seeded images when a record does not already have media.
 */
class WebsiteDemoSeeder extends Seeder
{
    /** Legacy one-sentence strings from earlier seed runs that are safe to upgrade to full copy. */
    private const LEGACY_DEMO_STRINGS = [
        'Welcome to our school and college',
        'Learning with care from Class 1 to Class 12.',
        'A demo institution used for local testing.',
        'We welcome every learner.',
        'We follow the national curriculum.',
        'See the current admission circular and apply online.',
        'Our office is open Sunday to Thursday.',
        'Name of the Principal',
        "Placeholder portrait. The school office can upload the principal's photo under Website, Sections.",
    ];

    public function run(CmsSeedService $cmsSeed, CmsDefaultsLoader $loader): void
    {
        $this->seedWebsiteSections();
        $this->syncCmsDefaults($cmsSeed, $loader);
        $this->seedNewsPosts();
        $this->seedGallery();
        $this->seedPublicNotices();
        $this->seedPublicEvents();
        $this->seedAdmissionCirculars();
    }

    private function seedWebsiteSections(): void
    {
        $sections = [
            'home_hero' => [
                'Welcome to our school and college',
                'আমাদের স্কুল ও কলেজে স্বাগতম',
                'A nurturing school and college community from Class 1 to Class 12, uniting strong academics, moral values, science laboratories, and co-curricular life.',
                'প্রথম থেকে দ্বাদশ শ্রেণি পর্যন্ত যত্নশীল শিক্ষা, নৈতিক মূল্যবোধ, আধুনিক বিজ্ঞানাগার এবং সহশিক্ষা কার্যক্রমের সমন্বয়ে গড়া একটি আদর্শ স্কুল ও কলেজ পরিবার।',
            ],
            'about' => [
                'About us',
                'আমাদের সম্পর্কে',
                "Founded with a vision to deliver accessible, high-standard education, our institution serves learners from Primary through Higher Secondary levels in a disciplined, supportive environment.\n\nWith experienced educators, modern classrooms, well-equipped science and ICT laboratories, and active partnership with parents, we prepare students not only for board examinations but for purposeful, ethical lives.",
                "মানসম্মত ও সহজলভ্য শিক্ষার লক্ষ্য নিয়ে প্রতিষ্ঠিত আমাদের বিদ্যালয় প্রাথমিক থেকে উচ্চ মাধ্যমিক স্তর পর্যন্ত শিক্ষার্থীদের শৃঙ্খলাপূর্ণ ও আন্তরিক পরিবেশে পাঠদান করে।\n\nঅভিজ্ঞ শিক্ষকমণ্ডলী, আধুনিক শ্রেণিকক্ষ, সমৃদ্ধ বিজ্ঞান ও আইসিটি ল্যাব এবং অভিভাবকদের সঙ্গে নিয়মিত যোগাযোগের মাধ্যমে আমরা শিক্ষার্থীদের বোর্ড পরীক্ষার পাশাপাশি নৈতিক ও দায়িত্বশীল নাগরিক হিসেবে গড়ে তুলি।",
            ],
            'principal_message' => [
                "Principal's message",
                'অধ্যক্ষের বাণী',
                "Dear Students, Parents, and Well-wishers,\n\nIt is my privilege to welcome you to our school and college community. Education is more than preparing for examinations—it is the steady shaping of character, curiosity, discipline, and compassion. Every morning when our campus fills with students from Class 1 to Class 12, we are reminded of the trust families place in us.\n\nOur dedicated teachers strive to make every classroom welcoming, structured, and engaging. Alongside strong foundations in Bangla, English, Mathematics, Science, and ICT, we encourage active participation in sports, cultural programmes, and community values so every learner discovers their voice.\n\nWe warmly invite parents to stay closely connected with teachers through notices, progress reviews, and campus events. Together, let us guide our children toward excellence and integrity.",
                "প্রিয় শিক্ষার্থী, অভিভাবক ও শুভানুধ্যায়ী,\n\nআমাদের স্কুল ও কলেজ পরিবারে আপনাদের আন্তরিক স্বাগতম। শিক্ষা কেবল পরীক্ষার প্রস্তুতি নয়; এটি চরিত্র, কৌতূহল, শৃঙ্খলা ও মানবিকতার সমন্বিত বিকাশ। প্রথম থেকে দ্বাদশ শ্রেণির শিক্ষার্থীরা যখন প্রতিদিন সকালে ক্যাম্পাসে আসে, তখন অভিভাবকদের আস্থার দায়িত্ব আমাদের নতুনভাবে অনুপ্রাণিত করে।\n\nআমাদের নিবেদিতপ্রাণ শিক্ষকেরা প্রতিটি শ্রেণিকক্ষকে নিরাপদ, আনন্দময় ও ফলপ্রসূ করে তুলতে নিরলস কাজ করছেন। বাংলা, ইংরেজি, গণিত, বিজ্ঞান ও আইসিটি শিক্ষার পাশাপাশি খেলাধুলা, সাংস্কৃতিক চর্চা ও নৈতিক শিক্ষায় অংশগ্রহণের মাধ্যমে প্রতিটি শিক্ষার্থীর প্রতিভা বিকশিত হয়।\n\nসন্তানদের অগ্রগতিতে অভিভাবকদের সক্রিয় অংশগ্রহণ আমাদের সবচেয়ে বড় শক্তি। আসুন, সম্মিলিত প্রচেষ্টায় আগামী প্রজন্মকে যোগ্য ও সৎ নাগরিক হিসেবে গড়ে তুলি।",
            ],
            'academic_info' => [
                'Academics',
                'একাডেমিক তথ্য',
                'Our academic structure guides students step by step from early literacy in Class 1 through Science, Humanities, and Business Studies in Class 12. Each term combines structured classroom instruction, practical laboratory sessions, and continuous assessment.',
                'আমাদের একাডেমিক কাঠামো প্রথম শ্রেণির প্রাথমিক ভিত্তি থেকে শুরু করে দ্বাদশ শ্রেণির বিজ্ঞান, মানবিক ও ব্যবসায় শিক্ষা পর্যন্ত ধাপে ধাপে শিক্ষার্থীদের প্রস্তুত করে। প্রতিটি সেমিস্টারে শ্রেণিকক্ষের পাঠদান, ব্যবহারিক ল্যাব ও নিয়মিত মূল্যায়নের সমন্বয় রয়েছে।',
            ],
            'admission_info' => [
                'Admission',
                'ভর্তি',
                'We welcome applications from enthusiastic learners across Primary, Junior, Secondary, and Higher Secondary levels. Browse the open admission circulars below to review available seats, dates, and required documents before submitting your online application.',
                'প্রাথমিক, নিম্ন মাধ্যমিক, মাধ্যমিক ও উচ্চ মাধ্যমিক স্তরে আগ্রহী শিক্ষার্থীদের ভর্তির আবেদনকে আমরা স্বাগত জানাই। অনলাইনে আবেদন করার আগে নিচের চলমান ভর্তি বিজ্ঞপ্তি, আসন সংখ্যা, তারিখ ও প্রয়োজনীয় কাগজপত্র দেখে নিন।',
            ],
            'contact' => [
                'Contact',
                'যোগাযোগ',
                'Our school office welcomes inquiries from parents, students, and visitors regarding admissions, academic records, tuition fees, and campus visits. Use the contact form or reach us directly by phone or email during office hours.',
                'ভর্তি, একাডেমিক সনদ, বেতন ও ফি কিংবা ক্যাম্পাস পরিদর্শন সংক্রান্ত যেকোনো তথ্যের জন্য আমাদের বিদ্যালয় অফিস সবসময় প্রস্তুত। নিচের ফর্মের মাধ্যমে বার্তা পাঠাতে পারেন অথবা অফিস চলাকালীন সরাসরি ফোন বা ইমেইলে যোগাযোগ করতে পারেন।',
            ],
        ];

        $order = 0;

        foreach ($sections as $key => [$title, $titleBn, $content, $contentBn]) {
            WebsiteSection::query()->updateOrCreate(['key' => $key], [
                'title' => $title,
                'title_bn' => $titleBn,
                'content' => $content,
                'content_bn' => $contentBn,
                'sort_order' => $order++,
                'is_active' => true,
            ]);
        }
    }

    /**
     * Seeds any newly added CMS page keys and upgrades blank or legacy one-sentence demo fields
     * without touching content already customized by an administrator.
     */
    private function syncCmsDefaults(CmsSeedService $cmsSeed, CmsDefaultsLoader $loader): void
    {
        $cmsSeed->seed(importLegacy: false);

        foreach ($loader->load()['pages'] as $pageData) {
            $page = CmsPage::query()->where('slug', $pageData['slug'])->first();

            if ($page === null) {
                continue;
            }

            if (($pageData['default_banner'] ?? null) !== null) {
                if ($page->default_banner !== $pageData['default_banner']) {
                    $page->update(['default_banner' => $pageData['default_banner']]);
                }

                $this->attachSeededImage($page, "{$pageData['default_banner']}.webp");
            }

            foreach ($pageData['contents'] as $item) {
                $row = CmsPageContent::query()
                    ->where('cms_page_id', $page->id)
                    ->where('key', $item['key'])
                    ->first();

                if ($row === null) {
                    continue;
                }

                if ($row->type === CmsContentType::Image && ($item['default_image'] ?? null) !== null) {
                    if ($row->default_image !== $item['default_image']) {
                        $row->update([
                            'default_image' => $item['default_image'],
                            'group' => $item['group'],
                            'label' => $item['label'],
                            'sort_order' => $item['sort_order'],
                        ]);
                    }

                    $this->attachSeededImage($row, "{$item['default_image']}.webp");

                    continue;
                }

                $isEmptyOrLegacy = $row->value === null
                    || trim($row->value) === ''
                    || in_array(trim($row->value), self::LEGACY_DEMO_STRINGS, true);

                if ($item['value'] !== null && $isEmptyOrLegacy) {
                    $row->update([
                        'value' => $item['value'],
                        'value_bn' => $item['value_bn'] ?? $row->value_bn,
                        'group' => $item['group'],
                        'label' => $item['label'],
                        'sort_order' => $item['sort_order'],
                    ]);
                }
            }
        }
    }

    private function seedNewsPosts(): void
    {
        $adminId = User::query()->where('email', 'admin@school.test')->value('id');

        $posts = [
            [
                'slug' => 'annual-sports-announced',
                'title' => 'Annual Sports Day & Inter-House Athletics Celebrated with Enthusiasm',
                'title_bn' => 'উৎসবমুখর পরিবেশে বার্ষিক ক্রীড়া ও আন্তঃহাউস অ্যাথলেটিকস অনুষ্ঠিত',
                'body' => "Students across all classes took part in our Annual Sports Day on the main playground, showcasing teamwork, sportsmanship, and athletic spirit.\n\nEvents included 100m and 400m sprints, relay races, long jump, high jump, shot put, and traditional team games. Parents, alumni, and local dignitaries cheered from the pavilion as house champions lifted the annual trophy.\n\nWinners received medals and certificates from the Principal, who reminded learners that physical fitness and fair play remain central to holistic education.",
                'body_bn' => "বিদ্যালয়ের মূল খেলার মাঠে সব শ্রেণির শিক্ষার্থীদের স্বতঃস্ফূর্ত অংশগ্রহণে বার্ষিক ক্রীড়া প্রতিযোগিতা ও আন্তঃহাউস অ্যাথলেটিকস অনুষ্ঠিত হয়েছে।\n\n১০০ মিটার ও ৪০০ মিটার দৌড়, রিলে রেস, দীর্ঘ লম্ফ, উচ্চ লম্ফ ও দলগত খেলায় শিক্ষার্থীরা দারুণ নৈপুণ্য প্রদর্শন করে। অভিভাবক ও প্রাক্তন শিক্ষার্থীরা উপস্থিত থেকে প্রতিযোগীদের উৎসাহিত করেন।\n\nঅনুষ্ঠান শেষে বিজয়ীদের হাতে পদক ও সনদ তুলে দেন মাননীয় অধ্যক্ষ। তিনি পড়াশোনার পাশাপাশি নিয়মিত খেলাধুলার গুরুত্ব তুলে ধরেন।",
                'meta_title' => 'Annual Sports Day Highlights',
                'meta_description' => 'Students compete in track, field, and team events at the Annual Sports Day.',
                'days_ago' => 3,
                'image' => 'sports.webp',
            ],
            [
                'slug' => 'science-fair-results',
                'title' => 'Young Innovators Shine at Annual Science & Robotics Fair 2026',
                'title_bn' => 'বার্ষিক বিজ্ঞান ও রোবটিক্স মেলা ২০২৬-এ ক্ষুদে বিজ্ঞানীদের সাফল্য',
                'body' => "More than 45 student teams from Classes 6 to 12 presented working prototypes at this year's Science & Robotics Fair held in the Academic Block.\n\nProjects covered solar-powered irrigation, low-cost water filtration, smart classroom energy monitors, and Arduino-based traffic safety systems. Visiting faculty judges praised the originality, scientific clarity, and practical relevance of the exhibits.\n\nTop three teams from Junior, Secondary, and Higher Secondary divisions have been shortlisted to represent the institution at the district-level science olympiad.",
                'body_bn' => "ষষ্ঠ থেকে দ্বাদশ শ্রেণির ৪৫টিরও বেশি শিক্ষার্থী দল এ বছরের বিজ্ঞান ও রোবটিক্স মেলায় তাদের উদ্ভাবনী প্রকল্প প্রদর্শন করেছে।\n\nসৌরচালিত সেচ ব্যবস্থা, কম খরচে পানি বিশুদ্ধকরণ ফিল্টার, স্মার্ট এনার্জি মনিটর ও রোবটিক্স ভিত্তিক ট্রাফিক নিরাপত্তা প্রকল্প দর্শনার্থীদের প্রশংসা কুড়ায়।\n\nজুনিয়র, মাধ্যমিক ও উচ্চ মাধ্যমিক বিভাগের সেরা তিনটি করে দল জেলা পর্যায়ের বিজ্ঞান অলিম্পিয়াডে বিদ্যালয়ের প্রতিনিধিত্ব করবে।",
                'meta_title' => 'Science & Robotics Fair Results',
                'meta_description' => 'Student science prototypes and district olympiad qualifiers announced.',
                'days_ago' => 7,
                'image' => 'science-lab.webp',
            ],
            [
                'slug' => 'board-exam-excellence-2026',
                'title' => 'Outstanding SSC & HSC Board Results with 98.5% Pass Rate',
                'title_bn' => 'এসএসসি ও এইচএসসি বোর্ড পরীক্ষায় ৯৮.৫% পাসের হারসহ কৃতিত্বপূর্ণ ফলাফল',
                'body' => "We are proud to celebrate the remarkable performance of our SSC and HSC candidates, achieving an overall 98.5% pass rate with a record number of GPA-5 distinctions across Science, Commerce, and Humanities.\n\nSubject teachers conducted regular remedial clinics, model tests, and personalized feedback sessions throughout the academic year. Guardians also played a vital role by monitoring study routines at home.\n\nA formal felicitation ceremony for meritorious students and their parents will be held in the auditorium next month.",
                'body_bn' => "চলতি বছরের এসএসসি ও এইচএসসি বোর্ড পরীক্ষায় বিজ্ঞান, ব্যবসায় শিক্ষা ও মানবিক বিভাগে রেকর্ড সংখ্যক জিপিএ-৫ সহ সামগ্রিক ৯৮.৫% পাসের হার অর্জন করে শিক্ষার্থীরা গৌরবময় সাফল্য এনে দিয়েছে।\n\nসারা বছর বিষয়ভিত্তিক শিক্ষকদের নিবিড় তত্ত্বাবধান, মডেল টেস্ট ও নিয়মিত মূল্যায়ন এই সাফল্যে গুরুত্বপূর্ণ ভূমিকা রেখেছে।\n\nআগামী মাসে বিদ্যালয়ের অডিটোরিয়ামে কৃতি শিক্ষার্থী ও অভিভাবকদের নিয়ে সংবর্ধনা অনুষ্ঠান আয়োজন করা হবে।",
                'meta_title' => 'Board Exam Excellence',
                'meta_description' => 'Celebrating 98.5% pass rate and GPA-5 achievers in SSC and HSC examinations.',
                'days_ago' => 12,
                'image' => 'graduation.webp',
            ],
            [
                'slug' => 'annual-book-fair-reading-week',
                'title' => 'Library Week & Campus Book Fair Inspires Habit of Daily Reading',
                'title_bn' => 'বইমেলা ও পাঠাভ্যাস সপ্তাহে শিক্ষার্থীদের ব্যাপক সাড়া',
                'body' => "The school library hosted a week-long Campus Book Fair and Reading Challenge featuring over 1,200 new titles in Bangla literature, English classics, popular science, and biographies.\n\nEvery class attended guided reading hours, book-review workshops, and storytelling sessions led by language teachers. Students who completed five book reviews during the month received Reader of the Term badges.\n\nOver 400 new reference volumes have also been permanently added to the school library collection.",
                'body_bn' => "বিদ্যালয়ের লাইব্রেরির উদ্যোগে সপ্তাহব্যাপী ক্যাম্পাস বইমেলা ও পাঠাভ্যাস সপ্তাহ অনুষ্ঠিত হয়েছে, যেখানে বাংলা সাহিত্য, ইংরেজি ক্লাসিক, বিজ্ঞান ও জীবনীমূলক ১,২০০-এর বেশি নতুন বই প্রদর্শিত হয়।\n\nপ্রতিটি শ্রেণির শিক্ষার্থীরা পাঠচক্র, বই পর্যালোচনা কর্মশালা ও গল্প বলার আসরে অংশ নেয়।\n\nপাঠাগারের স্থায়ী সংগ্রহে আরও ৪০০টির বেশি নতুন রেফারেন্স ও গল্পের বই যুক্ত করা হয়েছে।",
                'meta_title' => 'Library Week & Campus Book Fair',
                'meta_description' => 'Students join reading workshops and expand the school library collection.',
                'days_ago' => 18,
                'image' => 'library.webp',
            ],
            [
                'slug' => 'cultural-debate-festival',
                'title' => 'Inter-Class Debate, Recitation & Cultural Competition Concludes',
                'title_bn' => 'আন্তঃশ্রেণি বিতর্ক, আবৃত্তি ও সাংস্কৃতিক প্রতিযোগিতা সম্পন্ন',
                'body' => "Creativity and eloquence took center stage during our three-day Cultural & Literary Festival. Students competed in parliamentary debate, poetry recitation, patriotic songs, folk dance, and poster art.\n\nJudges commended the clarity of thought shown by junior and senior debaters on topics ranging from digital literacy to environmental stewardship.\n\nCultural clubs are now preparing special performances for the upcoming Independence Day and Bangla New Year programmes.",
                'body_bn' => "তিন দিনব্যাপী সাংস্কৃতিক ও সাহিত্য উৎসবে শিক্ষার্থীদের সৃজনশীলতা ও বাগ্মিতার উজ্জ্বল প্রকাশ ঘটেছে। শিক্ষার্থীরা বিতর্ক, কবিতা আবৃত্তি, দেশাত্মবোধক গান, লোকনৃত্য ও চিত্রাঙ্কন প্রতিযোগিতায় অংশ নেয়।\n\nবিচারকমণ্ডলী ডিজিটাল সাক্ষরতা ও পরিবেশ সুরক্ষা বিষয়ক বিতর্কে শিক্ষার্থীদের যুক্তিনির্ভর উপস্থাপনার ভূয়সী প্রশংসা করেন।",
                'meta_title' => 'Cultural & Debate Competition',
                'meta_description' => 'Highlights from the three-day inter-class cultural and debate festival.',
                'days_ago' => 25,
                'image' => 'cultural.webp',
            ],
            [
                'slug' => 'green-campus-ict-upgrade',
                'title' => 'Upgraded Computer Lab & Green Campus Tree Plantation Drive Launched',
                'title_bn' => 'আধুনিক কম্পিউটার ল্যাব সম্প্রসারণ ও সবুজ ক্যাম্পাস বৃক্ষরোপণ কর্মসূচি শুরু',
                'body' => "To strengthen practical ICT education, the school has commissioned 20 additional desktop workstations with high-speed fiber connectivity and interactive projection tools in the Computer Laboratory.\n\nAlongside the digital upgrade, our Eco Club and Scouts planted 150 native shade and fruit saplings along the campus boundary and courtyard.\n\nStudents pledged to nurture each sapling across the academic year as part of their environmental stewardship activities.",
                'body_bn' => "ব্যবহারিক তথ্য ও যোগাযোগ প্রযুক্তি শিক্ষা জোরদার করতে কম্পিউটার ল্যাবে দ্রুতগতির ইন্টারনেট ও প্রজেক্টরসহ ২০টি নতুন ডেস্কটপ কম্পিউটার যুক্ত করা হয়েছে।\n\nপাশাপাশি ইকো ক্লাব ও স্কাউট দলের উদ্যোগে ক্যাম্পাসের চারপাশে ১৫০টি ছায়াদানকারী ও ফলদ বৃক্ষের চারা রোপণ করা হয়েছে।",
                'meta_title' => 'ICT Lab Upgrade & Green Campus Drive',
                'meta_description' => 'New computer workstations and 150 saplings added across the campus.',
                'days_ago' => 32,
                'image' => 'campus-building.webp',
            ],
        ];

        foreach ($posts as $item) {
            $post = NewsPost::query()->withTrashed()->updateOrCreate(['slug' => $item['slug']], [
                'title' => $item['title'],
                'title_bn' => $item['title_bn'],
                'body' => $item['body'],
                'body_bn' => $item['body_bn'],
                'meta_title' => $item['meta_title'],
                'meta_description' => $item['meta_description'],
                'is_published' => true,
                'published_at' => now()->subDays($item['days_ago']),
                'created_by' => $adminId,
                'deleted_at' => null,
            ]);

            $this->attachSeededImage($post, $item['image']);
        }
    }

    private function seedGallery(): void
    {
        $albums = [
            [
                'title' => 'Campus',
                'title_bn' => 'ক্যাম্পাস ও শ্রেণিকক্ষ',
                'sort_order' => 1,
                'photos' => [
                    ['hero-campus.webp', 'Main academic building and shaded campus courtyard'],
                    ['campus-building.webp', 'Multi-storey classroom wing surrounded by greenery'],
                    ['classroom.webp', 'Interactive morning lesson in a bright classroom'],
                    ['teaching.webp', 'Small-group mentoring with subject teachers'],
                ],
            ],
            [
                'title' => 'Science & ICT Labs',
                'title_bn' => 'বিজ্ঞান ও কম্পিউটার ল্যাব',
                'sort_order' => 2,
                'photos' => [
                    ['science-lab.webp', 'Physics and biology equipment ready for practical sessions'],
                    ['computer-lab.webp', 'Students practising coding and ICT skills in the computer lab'],
                    ['teaching.webp', 'Hands-on guidance during laboratory project work'],
                    ['learners.webp', 'Secondary students preparing science fair models'],
                ],
            ],
            [
                'title' => 'Library & Learning',
                'title_bn' => 'লাইব্রেরি ও পাঠচর্চা',
                'sort_order' => 3,
                'photos' => [
                    ['library.webp', 'Quiet reading hours inside the central school library'],
                    ['library-reader.webp', 'Primary learners exploring illustrated storybooks'],
                    ['students-girls.webp', 'Study group after afternoon reading workshop'],
                    ['students-group.webp', 'Classmates collaborating on term assignments'],
                ],
            ],
            [
                'title' => 'Annual Sports Day',
                'title_bn' => 'বার্ষিক ক্রীড়া দিবস',
                'sort_order' => 4,
                'photos' => [
                    ['sports.webp', 'Inter-house football match on the school playground'],
                    ['students-group.webp', 'Winning house athletes celebrating after the finals'],
                    ['hero-campus.webp', 'Opening march-past across the campus grounds'],
                    ['transport.webp', 'School transport ready for inter-school sports fixtures'],
                ],
            ],
            [
                'title' => 'Cultural & Art Activities',
                'title_bn' => 'সাংস্কৃতিক ও চারুকলা উৎসব',
                'sort_order' => 5,
                'photos' => [
                    ['cultural.webp', 'Traditional folk dance performance on campus lawn'],
                    ['art-class.webp', 'Young student painting during weekly fine-arts period'],
                    ['students-girls.webp', 'Cultural team rehearsing for the annual celebration'],
                    ['classroom.webp', 'Debate and recitation rounds in the seminar room'],
                ],
            ],
            [
                'title' => 'Graduation & Achievements',
                'title_bn' => 'সমাবর্তন ও কৃতিত্ব',
                'sort_order' => 6,
                'photos' => [
                    ['graduation.webp', 'Graduating batch celebrating academic milestones'],
                    ['learners.webp', 'Merit award recipients at the annual prize giving'],
                    ['campus-building.webp', 'Campus decorated for the annual convocation day'],
                    ['students-group.webp', 'Senior batch together before final board examinations'],
                ],
            ],
        ];

        foreach ($albums as $albumData) {
            $album = GalleryAlbum::query()->updateOrCreate(['title' => $albumData['title']], [
                'title_bn' => $albumData['title_bn'],
                'is_published' => true,
                'sort_order' => $albumData['sort_order'],
            ]);

            foreach ($albumData['photos'] as $index => [$asset, $caption]) {
                $photo = GalleryPhoto::query()->updateOrCreate(
                    ['gallery_album_id' => $album->id, 'sort_order' => $index + 1],
                    ['caption' => $caption],
                );

                $this->attachSeededImage($photo, $asset);
            }
        }
    }

    private function seedPublicNotices(): void
    {
        $adminId = User::query()->where('email', 'admin@school.test')->value('id');

        $notices = [
            [
                'title' => 'Welcome to the new session',
                'title_bn' => 'নতুন শিক্ষাবর্ষে স্বাগতম',
                'body' => "Classes for the 2026 academic session begin Sunday at 8:00 AM as per the published routine.\n\nStudents are requested to attend in full school uniform with textbooks and diaries.",
                'body_bn' => "প্রকাশিত রুটিন অনুযায়ী ২০২৬ শিক্ষাবর্ষের ক্লাস রবিবার সকাল ৮:০০ টায় শুরু হবে।\n\nসব শিক্ষার্থীকে নির্ধারিত ইউনিফর্ম ও পাঠ্যবইসহ সময়মতো উপস্থিত থাকার জন্য অনুরোধ করা হচ্ছে।",
                'type' => 'general',
                'days_ago' => 1,
            ],
            [
                'title' => 'Admission circular open for Classes 1 to 11 (Session 2026)',
                'title_bn' => '২০২৬ শিক্ষাবর্ষে ১ম থেকে একাদশ শ্রেণিতে ভর্তি বিজ্ঞপ্তি প্রকাশ',
                'body' => "Online admission applications are open for eligible students from Class 1 to Class 11.\n\nApplicants can submit forms online from the Admission page and track their application status using their tracking code.",
                'body_bn' => "প্রথম থেকে একাদশ শ্রেণিতে যোগ্য শিক্ষার্থীদের অনলাইন ভর্তি আবেদন শুরু হয়েছে।\n\nভর্তি পাতা থেকে অনলাইনে আবেদন জমা দিয়ে ট্র্যাকিং কোডের মাধ্যমে আবেদনের অবস্থা জানা যাবে।",
                'type' => 'admission',
                'days_ago' => 2,
            ],
            [
                'title' => 'Half-yearly examination schedule & admit card distribution',
                'title_bn' => 'অর্ধবার্ষিক পরীক্ষার সময়সূচি ও প্রবেশপত্র বিতরণ সংক্রান্ত বিজ্ঞপ্তি',
                'body' => "The Half-Yearly Examination for Classes 1 to 10 will commence in the second week of next month.\n\nStudents must clear tuition dues and collect admit cards from their respective class teachers three days prior to the examination.",
                'body_bn' => "প্রথম থেকে দশম শ্রেণির অর্ধবার্ষিক পরীক্ষা আগামী মাসের দ্বিতীয় সপ্তাহে শুরু হবে।\n\nপরীক্ষার অন্তত তিন দিন আগে নিজ নিজ শ্রেণিশিক্ষকের কাছ থেকে প্রবেশপত্র সংগ্রহ করতে হবে।",
                'type' => 'exam',
                'days_ago' => 4,
            ],
            [
                'title' => 'Parent-Teacher Meeting for Term Progress Review',
                'title_bn' => 'শিক্ষার্থীদের অগ্রগতি পর্যালোচনায় অভিভাবক-শিক্ষক মতবিনিময় সভা',
                'body' => "A Parent-Teacher Meeting will be held in the main auditorium on Saturday from 10:00 AM to 1:00 PM.\n\nGuardians are warmly invited to review attendance, class test marks, and academic feedback with subject teachers.",
                'body_bn' => "আগামী শনিবার সকাল ১০:০০ টা থেকে দুপুর ১:০০ টা পর্যন্ত বিদ্যালয়ের অডিটোরিয়ামে অভিভাবক-শিক্ষক সভা অনুষ্ঠিত হবে।\n\nঅভিভাবকদের উপস্থিত হয়ে সন্তানের উপস্থিতি ও পরীক্ষার অগ্রগতি সম্পর্কে আলোচনা করার অনুরোধ জানানো হচ্ছে।",
                'type' => 'general',
                'days_ago' => 6,
            ],
            [
                'title' => 'SSC & HSC Model Test Merit List & Scholarship Notice',
                'title_bn' => 'এসএসসি ও এইচএসসি মডেল টেস্টের মেধা তালিকা ও বৃত্তি বিজ্ঞপ্তি',
                'body' => "The merit list for the recent SSC and HSC Model Tests has been published on the academic notice board.\n\nTop three achievers from Science, Commerce, and Humanities will receive term merit scholarships at the assembly.",
                'body_bn' => "সম্প্রতি অনুষ্ঠিত এসএসসি ও এইচএসসি মডেল টেস্টের মেধা তালিকা প্রকাশ করা হয়েছে।\n\nবিজ্ঞান, ব্যবসায় শিক্ষা ও মানবিক বিভাগের শীর্ষ তিনজন শিক্ষার্থীকে মেধাবৃত্তি প্রদান করা হবে।",
                'type' => 'result',
                'days_ago' => 9,
            ],
            [
                'title' => 'Public Holiday Notice: National Independence Day',
                'title_bn' => 'মহান স্বাধীনতা দিবস উপলক্ষে সরকারি ছুটি ও আলোচনা সভা',
                'body' => "The campus will observe a special morning assembly, flag hoisting, and cultural tribute on March 26 at 8:30 AM.\n\nRegular classes will remain suspended on the holiday and resume the next working day.",
                'body_bn' => "আগামী ২৬শে মার্চ সকাল ৮:৩০ মিনিটে জাতীয় পতাকা উত্তোলন ও আলোচনা সভা অনুষ্ঠিত হবে।\n\nএদিন নিয়মিত পাঠদান বন্ধ থাকবে এবং পরবর্তী কর্মদিবস থেকে যথারীতি ক্লাস চলবে।",
                'type' => 'holiday',
                'days_ago' => 11,
            ],
            [
                'title' => 'Library Membership Renewal & Book Fair Schedule',
                'title_bn' => 'লাইব্রেরি সদস্যপদ নবায়ন ও ক্যাম্পাস বইমেলার সময়সূচি',
                'body' => "Students of Classes 3 to 12 are requested to renew their library cards at the reading room desk.\n\nExtended reading hours will remain open from 1:30 PM to 4:00 PM throughout the Campus Book Fair.",
                'body_bn' => "তৃতীয় থেকে দ্বাদশ শ্রেণির শিক্ষার্থীদের লাইব্রেরি কার্ড নবায়নের জন্য অনুরোধ করা হচ্ছে।\n\nক্যাম্পাস বইমেলা চলাকালীন দুপুর ১:৩০ থেকে বিকাল ৪:০০ পর্যন্ত পাঠকক্ষ খোলা থাকবে।",
                'type' => 'general',
                'days_ago' => 14,
            ],
            [
                'title' => 'School Uniform, Punctuality & Campus Safety Guidelines',
                'title_bn' => 'বিদ্যালয়ের ইউনিফর্ম, সময়ানুবর্তিতা ও ক্যাম্পাস নিরাপত্তা নির্দেশিকা',
                'body' => "All learners must arrive before the morning assembly bell at 7:55 AM and carry their student ID card inside the campus.\n\nGuardians dropping off or picking up students are requested to use the designated front gate zone.",
                'body_bn' => "সকল শিক্ষার্থীকে সকাল ৭:৫৫ মিনিটের আগে অ্যাসেম্বলির জন্য উপস্থিত হতে হবে এবং ক্যাম্পাসে শিক্ষার্থী আইডি কার্ড বহন করতে হবে।\n\nঅভিভাবকদের নির্ধারিত প্রধান ফটক ব্যবহার করার অনুরোধ জানানো হচ্ছে।",
                'type' => 'general',
                'days_ago' => 20,
            ],
        ];

        foreach ($notices as $item) {
            Notice::query()->withTrashed()->updateOrCreate(['title' => $item['title']], [
                'title_bn' => $item['title_bn'],
                'body' => $item['body'],
                'body_bn' => $item['body_bn'],
                'type' => $item['type'],
                'audience' => 'all',
                'is_public' => true,
                'is_published' => true,
                'published_at' => now()->subDays($item['days_ago']),
                'created_by' => $adminId,
                'deleted_at' => null,
            ]);
        }
    }

    private function seedPublicEvents(): void
    {
        $adminId = User::query()->where('email', 'admin@school.test')->value('id');

        $events = [
            [
                'title' => 'Annual Sports Day',
                'title_bn' => 'বার্ষিক ক্রীড়া প্রতিযোগিতা',
                'category' => 'sports',
                'days' => 14,
                'start_hour' => 9,
                'end_hour' => 15,
                'location' => 'School Playground',
                'description' => "Track and field events, house march-past, relay races, and football finals for all classes.\n\nGuardians, alumni, and well-wishers are warmly invited to join the celebration and prize distribution.",
                'description_bn' => "সব শ্রেণির জন্য দৌড়, রিলে রেস, মার্চপাস্ট ও ফুটবল ফাইনালসহ দিনব্যাপী ক্রীড়া আয়োজন।\n\nঅভিভাবক, প্রাক্তন শিক্ষার্থী ও শুভানুধ্যায়ীদের উপস্থিত থাকার জন্য আমন্ত্রণ জানানো হচ্ছে।",
                'image' => 'sports.webp',
            ],
            [
                'title' => 'Inter-House Debate & Quiz Championship',
                'title_bn' => 'আন্তঃহাউস বিতর্ক ও কুইজ প্রতিযোগিতা',
                'category' => 'educational',
                'days' => 21,
                'start_hour' => 10,
                'end_hour' => 13,
                'location' => 'Main Auditorium',
                'description' => "Final rounds of the English and Bangla parliamentary debate alongside general knowledge quiz competitions for Junior and Senior houses.",
                'description_bn' => "জুনিয়র ও সিনিয়র হাউসের শিক্ষার্থীদের অংশগ্রহণে বাংলা ও ইংরেজি বিতর্ক এবং সাধারণ জ্ঞান কুইজ প্রতিযোগিতার চূড়ান্ত পর্ব।",
                'image' => 'classroom.webp',
            ],
            [
                'title' => 'Cultural Evening',
                'title_bn' => 'সাংস্কৃতিক সন্ধ্যা',
                'category' => 'cultural',
                'days' => 30,
                'start_hour' => 15,
                'end_hour' => 18,
                'location' => 'Campus Open Stage',
                'description' => "An evening of music, poetry recitation, folk dance, and short stage plays performed by students across Primary and Secondary wings.",
                'description_bn' => "প্রাথমিক ও মাধ্যমিক শাখার শিক্ষার্থীদের পরিবেশনায় সংগীত, কবিতা আবৃত্তি, লোকনৃত্য ও নাটিকার মনোজ্ঞ সাংস্কৃতিক সন্ধ্যা।",
                'image' => 'cultural.webp',
            ],
            [
                'title' => 'ICT & Robotics Workshop for Secondary Students',
                'title_bn' => 'মাধ্যমিক শিক্ষার্থীদের জন্য আইসিটি ও রোবটিক্স কর্মশালা',
                'category' => 'educational',
                'days' => 38,
                'start_hour' => 11,
                'end_hour' => 14,
                'location' => 'Computer Laboratory',
                'description' => "Hands-on programming, circuit building, and digital problem-solving workshop led by the ICT department and invited university mentors.",
                'description_bn' => "আইসিটি বিভাগের শিক্ষক ও অতিথি প্রশিক্ষকদের পরিচালনায় প্রোগ্রামিং, সার্কিট ডিজাইন ও রোবটিক্স বিষয়ক ব্যবহারিক কর্মশালা।",
                'image' => 'computer-lab.webp',
            ],
            [
                'title' => 'Parent-Teacher Open House & Academic Review',
                'title_bn' => 'অভিভাবক-শিক্ষক ওপেন হাউস ও একাডেমিক পর্যালোচনা',
                'category' => 'other',
                'days' => 45,
                'start_hour' => 10,
                'end_hour' => 13,
                'location' => 'Academic Block',
                'description' => "One-on-one consultations with class and subject teachers to review term progress, attendance, and learning support plans.",
                'description_bn' => "শিক্ষার্থীদের সেমিস্টারের অগ্রগতি, উপস্থিতি ও পড়াশোনার পরিকল্পনা নিয়ে শ্রেণিশিক্ষক ও বিষয়ভিত্তিক শিক্ষকদের সঙ্গে মতবিনিময়।",
                'image' => 'teaching.webp',
            ],
            [
                'title' => 'Science Fair',
                'title_bn' => 'বিজ্ঞান মেলা',
                'category' => 'educational',
                'days' => -20,
                'start_hour' => 10,
                'end_hour' => 14,
                'location' => 'Science Building',
                'description' => "Annual exhibition featuring over 45 physics, chemistry, environmental science, and robotics projects built by students from Classes 6 to 12.",
                'description_bn' => "ষষ্ঠ থেকে দ্বাদশ শ্রেণির শিক্ষার্থীদের তৈরি ৪৫টিরও বেশি পদার্থ, রসায়ন, পরিবেশ বিজ্ঞান ও রোবটিক্স প্রকল্পের প্রদর্শনী।",
                'image' => 'science-lab.webp',
            ],
            [
                'title' => 'Annual Art Exhibition & Book Fair',
                'title_bn' => 'বার্ষিক চিত্রকলা প্রদর্শনী ও বইমেলা',
                'category' => 'cultural',
                'days' => -35,
                'start_hour' => 9,
                'end_hour' => 16,
                'location' => 'School Library & Hall',
                'description' => "Student paintings, calligraphy, craft displays, and a curated campus book fair promoting reading habits among young learners.",
                'description_bn' => "শিক্ষার্থীদের আঁকা ছবি, ক্যালিগ্রাফি ও হস্তশিল্প প্রদর্শনীর পাশাপাশি পাঠাভ্যাস গড়ে তুলতে ক্যাম্পাস বইমেলার আয়োজন।",
                'image' => 'art-class.webp',
            ],
            [
                'title' => 'Merit Award & Graduation Ceremony',
                'title_bn' => 'কৃতি শিক্ষার্থী সংবর্ধনা ও সমাবর্তন অনুষ্ঠান',
                'category' => 'other',
                'days' => -50,
                'start_hour' => 10,
                'end_hour' => 13,
                'location' => 'Main Auditorium',
                'description' => "Felicitation of board examination top scorers, attendance awardees, and graduating Higher Secondary learners with parents and faculty.",
                'description_bn' => "বোর্ড পরীক্ষায় কৃতিত্ব অর্জনকারী শিক্ষার্থী, শতভাগ উপস্থিতি পুরস্কারপ্রাপ্ত ও উচ্চ মাধ্যমিক উত্তীর্ণ শিক্ষার্থীদের সংবর্ধনা।",
                'image' => 'graduation.webp',
            ],
        ];

        foreach ($events as $item) {
            $event = SchoolEvent::query()->withTrashed()->updateOrCreate(['title' => $item['title']], [
                'title_bn' => $item['title_bn'],
                'description' => $item['description'],
                'description_bn' => $item['description_bn'],
                'category' => $item['category'],
                'start_at' => now()->addDays($item['days'])->setTime($item['start_hour'], 0),
                'end_at' => now()->addDays($item['days'])->setTime($item['end_hour'], 0),
                'location' => $item['location'],
                'is_public' => true,
                'is_published' => true,
                'created_by' => $adminId,
                'deleted_at' => null,
            ]);

            $this->attachSeededImage($event, $item['image']);
        }
    }

    private function seedAdmissionCirculars(): void
    {
        $session = AcademicSession::query()->where('is_current', true)->first();

        if ($session === null) {
            return;
        }

        $schoolClasses = SchoolClass::query()->where('is_active', true)->where('level', '<=', 10)->orderBy('sort_order')->get();
        $collegeClasses = SchoolClass::query()->where('is_active', true)->where('level', '>=', 11)->orderBy('sort_order')->get();

        if ($schoolClasses->isNotEmpty()) {
            $schoolCircular = AdmissionCircular::query()->updateOrCreate(
                ['academic_session_id' => $session->id, 'title' => 'Admission open'],
                [
                    'title_bn' => '২০২৬ শিক্ষাবর্ষে বিদ্যালয় শাখায় ভর্তি চলছে',
                    'description' => "Online admission applications are now open for Primary, Junior, and Secondary classes (Classes 1 to 10) for the 2026 academic session.\n\nApplicants will sit for a brief friendly assessment and submit required documents at the office upon confirmation.",
                    'description_bn' => "২০২৬ শিক্ষাবর্ষে প্রাথমিক, নিম্ন মাধ্যমিক ও মাধ্যমিক শাখায় (প্রথম থেকে দশম শ্রেণি) অনলাইন ভর্তি আবেদন গ্রহণ করা হচ্ছে।\n\nনির্বাচিত আবেদনকারীদের সংক্ষিপ্ত মূল্যায়ন ও কাগজপত্র যাচাইয়ের মাধ্যমে চূড়ান্ত ভর্তি সম্পন্ন করা হবে।",
                    'start_date' => now()->subDays(5)->toDateString(),
                    'end_date' => now()->addMonths(2)->toDateString(),
                    'is_active' => true,
                ],
            );

            $schoolCircular->classes()->sync(
                $schoolClasses->mapWithKeys(fn (SchoolClass $class): array => [$class->id => ['seats' => $class->level <= 5 ? 45 : 60]])->all()
            );
        }

        if ($collegeClasses->isNotEmpty()) {
            $collegeCircular = AdmissionCircular::query()->updateOrCreate(
                ['academic_session_id' => $session->id, 'title' => 'Higher Secondary (HSC) Admission Circular 2026'],
                [
                    'title_bn' => 'একাদশ ও দ্বাদশ শ্রেণি (উচ্চ মাধ্যমিক) ভর্তি বিজ্ঞপ্তি ২০২৬',
                    'description' => "Applications are open for Higher Secondary Science, Business Studies, and Humanities groups.\n\nStudents with eligible SSC GPA may apply online and upload academic transcripts for verification.",
                    'description_bn' => "উচ্চ মাধ্যমিক স্তরে বিজ্ঞান, ব্যবসায় শিক্ষা ও মানবিক বিভাগে ভর্তি আবেদন চলছে।\n\nএসএসসি পরীক্ষায় উত্তীর্ণ যোগ্য শিক্ষার্থীরা অনলাইনে আবেদন করতে পারবে।",
                    'start_date' => now()->subDays(2)->toDateString(),
                    'end_date' => now()->addMonths(3)->toDateString(),
                    'is_active' => true,
                ],
            );

            $collegeCircular->classes()->sync(
                $collegeClasses->mapWithKeys(fn (SchoolClass $class): array => [$class->id => ['seats' => 80]])->all()
            );
        }
    }

    private function attachSeededImage(HasMedia $model, string $filename): void
    {
        $collection = method_exists($model, 'imageCollection') ? $model->imageCollection() : 'image';

        if ($model->getMedia($collection)->isNotEmpty()) {
            return;
        }

        $path = database_path("seeders/assets/site/{$filename}");

        if (! File::exists($path)) {
            return;
        }

        $model->addMedia($path)
            ->preservingOriginal()
            ->usingFileName(pathinfo($filename, PATHINFO_FILENAME).'-'.substr(md5($filename.$model->getKey()), 0, 6).'.webp')
            ->toMediaCollection($collection, 'public');

        $model->unsetRelation('media');
    }
}
