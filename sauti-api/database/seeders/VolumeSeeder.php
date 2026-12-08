<?php

namespace Database\Seeders;

use App\Models\Author;
use App\Models\Collection;
use App\Models\Comment;
use App\Models\Community;
use App\Models\CommunityComment;
use App\Models\CommunityMembership;
use App\Models\CommunityPost;
use App\Models\Enrollment;
use App\Models\LearningPath;
use App\Models\LearningPathItem;
use App\Models\LessonProgress;
use App\Models\MediaObject;
use App\Models\Post;
use App\Models\SavedItem;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Fills the app with realistic volume so the UI can be judged with real data:
 * 50 accounts, each with collections, a varied library, tags and shelves;
 * plus extra feed authors/posts and community discussion.
 *
 * Every record is keyed by a stable natural key, so re-running is safe.
 * No ingestion jobs are dispatched — statuses are written directly.
 *
 * Login for any account: viewer01@madini.demo … viewer50@madini.demo
 * Password: madini-demo-123
 */
class VolumeSeeder extends Seeder
{
    private const USER_COUNT = 50;

    private const PASSWORD = 'madini-demo-123';

    private const FIRST = ['Amina', 'Baraka', 'Nia', 'Kofi', 'Zawadi', 'Juma', 'Lena', 'Wanjiru', 'Tuko', 'Mbali', 'Kwame', 'Sana', 'Elias', 'Farah', 'Otieno', 'Asha', 'Mwangi', 'Hana', 'Daudi', 'Rehema'];

    private const LAST = ['Odhiambo', 'Mwangi', 'Achieng', 'Mensah', 'Moreau', 'Kamau', 'Juma', 'Otieno', 'Wanjiku', 'Kileo', 'Said', 'Njeri', 'Mutua', 'Cheruiyot', 'Bakari'];

    private const TITLES = [
        'Photosynthesis, start to finish: the light and dark reactions',
        'The Calvin cycle, explained slowly',
        'Jifunze Kiswahili: at the market',
        'Engineering faster Rubisco',
        'On slow productivity',
        'Spice routes of Zanzibar: a visual guide',
        'Astronomy for everyone: reading the night sky',
        'Statics, gently: lecture notes for first-year engineers',
        'The windowpane test: is your dough ready?',
        'Finding the Southern Cross in five minutes',
        'A short history of the printing press',
        'Rubisco and the problem with oxygen',
        'How bridges actually stand up',
        'Field notes from the Mara',
        'Cells under the microscope',
        'A beginner’s map of linear algebra',
        'Great ideas: philosophy in eight lessons',
        'Reading a balance sheet',
        'The physics of sound',
        'Data science without the hype',
        'Free classics to read online',
        'Economics 101: scarcity and choice',
        'Design systems from scratch',
        'Everyday Swahili: greetings and small talk',
        'Quantum mechanics, gently',
        'Stargazing with a small telescope',
        'How to take better notes',
        'The chemistry of bread',
        'A field guide to Nairobi street photography',
        'Machine learning, from first principles',
    ];

    private const CREATORS = [
        'Dr. Wanjiru Kamau', 'Mama Zawadi', 'Okafor, Lindqvist and Mutua',
        'Cal Newport', '@zanzibar.kitchen', 'Sky Notes Podcast',
        'Prof. H. Achieng', '@breadschool', 'Night Sky Kenya',
        'Mwalimu Juma', 'Lena Moreau', 'Amina Odhiambo',
        'Kofi Mensah', 'Madini Library', 'Open Courseware',
    ];

    private const PLATFORMS = [
        'YouTube', 'Apple Podcasts', 'arXiv', 'Substack', 'Instagram',
        'Spotify', 'TikTok', 'Vimeo', 'Medium', 'Coursera',
        'Khan Academy', 'Internet Archive', 'Web', 'Madini',
    ];

    private const KINDS = ['video', 'audio', 'article', 'pdf', 'image', 'link'];

    private const TAGS = [
        'biology', 'physics', 'languages', 'swahili', 'engineering',
        'astronomy', 'food', 'focus', 'history', 'maths',
        'design', 'photography', 'economics', 'reading', 'chemistry',
    ];

    private const COLLECTIONS = [
        'Biology 201', 'Swahili podcasts', 'Things to read Sunday',
        'Engineering basics', 'Night sky', 'Weekend reading',
        'Recipes to try', 'Design references', 'Lecture notes', 'Revisit soon',
    ];

    private const SHELVES = [
        'Quantum mechanics, gently', 'Everyday Swahili', 'Design systems from scratch',
        'Physics: the basics', 'Linear Algebra 18.06', 'Statistics for everyone',
        'Great ideas: philosophy', 'World history shelf', 'Data Science path',
    ];

    private const BODIES = [
        'If photorespiration never clicked for you, section 3 of this review explains it in two pages.',
        'Tried episode 12’s phrases at the market this morning. Small win, big grin.',
        'Clearest explanation of gluten development I have found. The windowpane test at minute 6 is worth the whole video.',
        'Every engineering student should read this before second year. A calm, clear walk through why bridges do not fall down.',
        'First time seeing cells under the microscope myself after watching the lecture three times. It is so different when it is your own slide.',
        'Clear skies tonight. This short guide on finding the Southern Cross is the one I send everyone.',
        'Saving this for Sunday. The section on carbon fixation is the clearest I have read.',
        'This is the kind of material I wish I had in first year. Keeping it.',
        'A calm, careful explanation without the hype. Exactly what I needed.',
        'Shared it to my shelf with the credit intact. That is the whole point.',
        'The transcript search found the exact sentence I was looking for. That still feels like magic.',
        'Reopened this three months later and it was still here. That is the promise.',
        'Short, free, and properly credited. More of this please.',
        'The diagrams in chapter 4 are worth the whole PDF.',
        'Practised the greetings on the way home. Got a laugh and a correction.',
        'This one failed to fetch, but the honest failure state told me exactly why.',
    ];

    private const CATEGORIES = ['Music', 'Poetry', 'Photography', 'Tech', 'Food', 'Nature'];

    private MediaObject $cloud;

    public function run(): void
    {
        $this->seedCloudObject();
        $users = $this->seedUsers();
        $this->seedFeed($users);
        $this->seedCommunities($users);

        $this->command?->info(sprintf(
            'Volume ready: %d accounts, %d saved items, %d feed posts. Login: viewer01@madini.demo / %s',
            count($users),
            SavedItem::count(),
            Post::count(),
            self::PASSWORD,
        ));
    }

    private function seedCloudObject(): void
    {
        $this->cloud = MediaObject::firstOrCreate(
            ['sha256' => hash('sha256', 'madini-volume-cloud-object')],
            [
                'path' => 'cloud/volume/madini-volume.zip',
                'bytes' => 96 * 1024 * 1024,
                'mime' => 'application/zip',
                'state' => 'cloud',
            ],
        );
        Storage::disk((string) config('services.media.cloud_disk', 'local'))
            ->put($this->cloud->path, "Madini volume cloud object\n");
    }

    /** @return array<int, User> */
    private function seedUsers(): array
    {
        $users = [];
        // Also give the primary demo account a fuller library.
        $users[] = User::updateOrCreate(
            ['email' => 'demo@madini.local'],
            ['name' => 'Demo Learner', 'password' => Hash::make('madini-demo-123'), 'is_admin' => true, 'summaries_enabled' => true],
        );

        for ($i = 1; $i <= self::USER_COUNT; $i++) {
            $first = self::FIRST[$i % count(self::FIRST)];
            $last = self::LAST[($i * 7) % count(self::LAST)];
            $users[] = User::firstOrCreate(
                ['email' => sprintf('viewer%02d@madini.demo', $i)],
                [
                    'name' => "{$first} {$last}",
                    'password' => Hash::make(self::PASSWORD),
                    'summaries_enabled' => (bool) ($i % 2),
                ],
            );
        }

        foreach ($users as $index => $user) {
            $this->seedLibraryFor($user, $index);
            $this->seedShelvesFor($user, $index);
        }

        return $users;
    }

    private function seedLibraryFor(User $user, int $index): void
    {
        $collections = [];
        $count = 3 + ($index % 4);
        for ($c = 0; $c < $count; $c++) {
            $name = self::COLLECTIONS[($index + $c) % count(self::COLLECTIONS)];
            $collections[] = Collection::firstOrCreate(['user_id' => $user->id, 'name' => $name])->id;
        }

        $itemCount = 8 + ($index % 9);
        for ($j = 0; $j < $itemCount; $j++) {
            $n = ($index * 11 + $j * 7);
            $title = self::TITLES[$n % count(self::TITLES)];
            $kind = self::KINDS[$n % count(self::KINDS)];
            $statusRoll = $n % 20;
            $status = $statusRoll < 14 ? 'ready' : ($statusRoll < 17 ? 'link_only' : ($statusRoll < 19 ? 'failed' : 'queued'));
            $url = sprintf('https://source%02d.example.org/%s/%d-%d', ($n % 30) + 1, $kind, $index, $j);
            $tags = array_unique([
                self::TAGS[$n % count(self::TAGS)],
                self::TAGS[($n + 3) % count(self::TAGS)],
                self::TAGS[($n + 7) % count(self::TAGS)],
            ]);
            $cloudBacked = $status === 'ready' && in_array($kind, ['audio', 'pdf', 'article', 'image'], true);

            $item = SavedItem::updateOrCreate(
                ['user_id' => $user->id, 'url' => $url],
                [
                    'title' => $title,
                    'creator' => self::CREATORS[$n % count(self::CREATORS)],
                    'platform' => self::PLATFORMS[$n % count(self::PLATFORMS)],
                    'kind' => $kind,
                    'source_type' => 'link',
                    'status' => $status,
                    'failure_reason' => $status === 'failed'
                        ? 'The source could not be reached. Check the link and try again.'
                        : ($status === 'link_only' ? 'This stream is DRM-protected, so only the details were kept.' : null),
                    'note' => $status === 'ready' && $j % 5 === 0 ? 'Original removed. Your copy is safe.' : null,
                    'excerpt' => 'A short, credited excerpt from the material, kept so search can reach inside it.',
                    'body_text' => 'Section 3 discusses the core idea in plain language, with one worked example.',
                    'transcript' => in_array($kind, ['video', 'audio'], true)
                        ? 'In the Calvin cycle, the enzyme rubisco fixes carbon dioxide into a five-carbon sugar.'
                        : null,
                    'size_bytes' => $status === 'ready' ? (2 + ($n % 600)) * 1024 * 1024 : null,
                    'duration_seconds' => in_array($kind, ['video', 'audio'], true) ? 300 + ($n % 2700) : null,
                    'media_delivered_at' => $kind === 'video' && $status === 'ready' && $j % 3 === 0 ? now()->subDays($n % 40) : null,
                    'media_object_id' => $cloudBacked ? $this->cloud->id : null,
                    'collection_id' => $collections[$j % count($collections)],
                    'quality' => 'auto',
                    'license' => 'CC BY-NC-SA 4.0',
                    'provenance_verified' => true,
                    'captured_at' => now()->subDays($n % 180),
                    'fetched_at' => $status === 'ready' ? now()->subDays($n % 180) : null,
                ],
            );

            $ids = [];
            foreach ($tags as $name) {
                $ids[] = Tag::firstOrCreate(['user_id' => $user->id, 'name' => $name])->id;
            }
            $item->tags()->sync($ids);
        }
    }

    private function seedShelvesFor(User $user, int $index): void
    {
        $items = SavedItem::where('user_id', $user->id)->orderBy('id')->get();
        if ($items->isEmpty()) {
            return;
        }

        $shelfCount = 2 + ($index % 3);
        for ($s = 0; $s < $shelfCount; $s++) {
            $title = self::SHELVES[($index + $s) % count(self::SHELVES)];
            $path = LearningPath::firstOrCreate(
                ['user_id' => $user->id, 'title' => $title],
                [
                    'description' => 'An ordered path through saved material, with progress and private notes.',
                    'subject' => self::TAGS[($index + $s) % count(self::TAGS)],
                    'level' => ['beginner', 'intermediate', 'advanced'][$s % 3],
                    'visibility' => $s === 0 ? 'public' : 'private',
                    'license' => 'CC BY-NC-SA 4.0',
                    'estimated_minutes' => 60 + ($index % 6) * 30,
                ],
            );

            $enrollment = Enrollment::firstOrCreate(
                ['learning_path_id' => $path->id, 'user_id' => $user->id],
                ['status' => 'active', 'enrolled_at' => now()->subDays(5 + ($index % 40))],
            );

            $lessonCount = 2 + (($index + $s) % 4);
            $lessons = [];
            for ($p = 1; $p <= $lessonCount; $p++) {
                $saved = $items[($p + $s) % $items->count()];
                // Key by position: (path, position) is unique, and the demo
                // account may already have shelves from DemoSeeder at 1..n.
                $lessons[] = LearningPathItem::firstOrCreate(
                    ['learning_path_id' => $path->id, 'position' => $p],
                    ['saved_item_id' => $saved->id, 'instruction' => 'Work through this lesson, then take a note.'],
                );
            }

            $completed = ($index + $s) % ($lessonCount + 1);
            foreach ($lessons as $l => $lesson) {
                if ($l < $completed) {
                    LessonProgress::updateOrCreate(
                        ['enrollment_id' => $enrollment->id, 'learning_path_item_id' => $lesson->id],
                        ['status' => 'completed', 'completed_at' => now()->subDays($l + 1)],
                    );
                }
            }
        }
    }

    /** @param array<int, User> $users */
    private function seedFeed(array $users): void
    {
        $authors = [];
        for ($a = 0; $a < 14; $a++) {
            $first = self::FIRST[($a * 3) % count(self::FIRST)];
            $last = self::LAST[($a * 5) % count(self::LAST)];
            $handle = Str::slug("{$first} {$last}").'.'.($a + 1);
            $authors[] = Author::firstOrCreate(
                ['handle' => $handle],
                [
                    'name' => "{$first} {$last}",
                    'bio' => 'Collecting things worth learning from, and sharing them with credit.',
                    'stats' => (2 + ($a % 6)).' posts · '.(1 + ($a % 9)).'K likes',
                    'verified' => (bool) ($a % 3 === 0),
                    'avatar' => null,
                    'cover' => null,
                    'location' => ['Nairobi', 'Accra', 'Lyon', 'Dar es Salaam', 'Lagos'][$a % 5],
                    'followers' => 400 + ($a * 137) % 9000,
                ],
            );
        }

        for ($p = 0; $p < 44; $p++) {
            $author = $authors[$p % count($authors)];
            $body = self::BODIES[$p % count(self::BODIES)];
            $id = md5('madini-volume-post-'.$p);
            $commentCount = $p % 4;
            $kind = $p % 7 === 0 ? 'image' : ($p % 11 === 0 ? 'video' : 'text');
            $tags = array_unique([
                self::TAGS[$p % count(self::TAGS)],
                self::TAGS[($p + 4) % count(self::TAGS)],
            ]);

            $post = Post::updateOrCreate(
                ['id' => $id],
                [
                    'handle' => $author->handle,
                    'date' => now()->subDays($p % 60)->subHours($p % 24),
                    'category' => self::CATEGORIES[$p % count(self::CATEGORIES)],
                    'body' => $body,
                    'kind' => $kind,
                    'title' => $kind === 'text' ? null : self::TITLES[($p + 5) % count(self::TITLES)],
                    'tags' => array_values($tags),
                    'media' => $kind === 'text' ? null : 'https://picsum.photos/seed/'.$p.'/800/500',
                    'poster' => null,
                    'likes' => 3 + (($p * 17) % 240),
                    'comments' => $commentCount,
                    'reposts' => $p % 9,
                    'source' => null,
                ],
            );

            // Keep the comment count truthful.
            $existing = Comment::where('post_id', $post->id)->count();
            for ($c = $existing; $c < $commentCount; $c++) {
                Comment::create([
                    'post_id' => $post->id,
                    'user_id' => $users[($p + $c) % count($users)]->id,
                    'body' => self::BODIES[($p + $c + 3) % count(self::BODIES)],
                ]);
            }
        }
    }

    /** @param array<int, User> $users */
    private function seedCommunities(array $users): void
    {
        $communities = Community::orderBy('id')->get();
        if ($communities->isEmpty()) {
            return;
        }

        foreach ($users as $index => $user) {
            // Leave the primary demo account's curated memberships alone.
            if ($index === 0) {
                continue;
            }
            foreach ($communities as $c => $community) {
                // Each person belongs to 2–4 rooms; a few have pending requests.
                if (($index + $c) % 3 === 0) {
                    // firstOrCreate so re-seeding never downgrades a member.
                    CommunityMembership::firstOrCreate(
                        ['community_id' => $community->id, 'user_id' => $user->id],
                        ['status' => ($index + $c) % 11 === 0 ? 'requested' : 'member'],
                    );
                }
            }
        }

        foreach ($communities as $c => $community) {
            $memberIds = CommunityMembership::where('community_id', $community->id)
                ->where('status', 'member')->pluck('user_id')->all();
            if ($memberIds === []) {
                continue;
            }

            for ($p = 0; $p < 4; $p++) {
                $post = CommunityPost::firstOrCreate(
                    ['community_id' => $community->id, 'body' => self::BODIES[($c + $p * 3) % count(self::BODIES)]],
                    [
                        'user_id' => $memberIds[($p + $c) % count($memberIds)],
                        'publication_id' => null,
                        'hidden' => false,
                    ],
                );

                $commentCount = 1 + ($p % 2);
                $existing = CommunityComment::where('community_post_id', $post->id)->count();
                for ($cc = $existing; $cc < $commentCount; $cc++) {
                    CommunityComment::create([
                        'community_post_id' => $post->id,
                        'user_id' => $memberIds[($p + $cc + 1) % count($memberIds)],
                        'body' => self::BODIES[($c + $cc + 5) % count(self::BODIES)],
                    ]);
                }
            }
        }
    }
}
