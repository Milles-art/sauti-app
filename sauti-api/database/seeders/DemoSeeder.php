<?php

namespace Database\Seeders;

use App\Models\Collection;
use App\Models\Community;
use App\Models\CommunityCategory;
use App\Models\CommunityMembership;
use App\Models\Enrollment;
use App\Models\LearningPath;
use App\Models\LearningPathItem;
use App\Models\LessonProgress;
use App\Models\SavedItem;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Seeds the demo content the Madini frontend was designed against.
 *
 * Everything is keyed by a stable natural key (email, url, category+name,
 * title+user) so re-running `db:seed` is safe and idempotent. No queue jobs
 * are dispatched: statuses and byte counts are written directly.
 *
 * Demo login: demo@madini.local / madini-demo-123 (admin).
 */
class DemoSeeder extends Seeder
{
    private User $demo;

    public function run(): void
    {
        $this->seedUser();
        $this->seedLibrary();
        $this->seedCommunities();
        $this->seedShelves();

        $this->command?->info('Madini demo data ready. Sign in: demo@madini.local / madini-demo-123');
    }

    private function seedUser(): void
    {
        $this->demo = User::updateOrCreate(
            ['email' => 'demo@madini.local'],
            [
                'name' => 'Demo Learner',
                'password' => Hash::make('madini-demo-123'),
                'is_admin' => true,
                'summaries_enabled' => true,
            ],
        );
    }

    private function seedLibrary(): void
    {
        $collections = [];
        foreach (['Biology 201', 'Swahili podcasts', 'Things to read Sunday'] as $name) {
            $collections[$name] = Collection::firstOrCreate([
                'user_id' => $this->demo->id,
                'name' => $name,
            ])->id;
        }

        // One cloud object backs the small files: the quota endpoint can then
        // report real usage (~43 MB) instead of zero.
        $items = [
            [
                'url' => 'https://www.youtube.com/watch?v=photosynthesis',
                'title' => 'Photosynthesis, start to finish: the light and dark reactions',
                'creator' => 'Dr. Wanjiru Kamau', 'platform' => 'YouTube',
                'kind' => 'video', 'status' => 'ready',
                'collection' => 'Biology 201',
                'duration_seconds' => 41 * 60,
                'excerpt' => 'A full walk through the light-dependent reactions and the Calvin cycle.',
                'transcript' => 'In the Calvin cycle, the enzyme rubisco fixes carbon dioxide into a five-carbon sugar.',
                'tags' => ['biology', 'photosynthesis'],
            ],
            [
                'url' => 'https://podcasts.apple.com/jifunze-kiswahili/12',
                'title' => 'Jifunze Kiswahili, episode 12: at the market',
                'creator' => 'Mama Zawadi', 'platform' => 'Apple Podcasts',
                'kind' => 'audio', 'status' => 'ready',
                'collection' => 'Swahili podcasts',
                'duration_seconds' => 29 * 60,
                'body_text' => 'At the market: Habari? (How are you?) Bei gani? (How much is it?) Asante. (Thank you.)',
                'excerpt' => 'Greetings, bargaining and the phrases you actually need at the market.',
                'tags' => ['languages', 'swahili'],
            ],
            [
                'url' => 'https://arxiv.org/abs/rubisco-review',
                'title' => 'Engineering faster Rubisco: a review of carbon fixation efficiency',
                'creator' => 'Okafor, Lindqvist and Mutua', 'platform' => 'arXiv',
                'kind' => 'pdf', 'status' => 'ready',
                'collection' => 'Biology 201',
                'excerpt' => 'Rubisco is slow and easily confused by oxygen. This review compares engineering approaches.',
                'body_text' => 'Section 3 discusses C4 photosynthesis as a natural carbon-concentrating mechanism.',
                'tags' => ['biology', 'engineering'],
            ],
            [
                'url' => 'https://calnewport.substack.com/slow-productivity',
                'title' => 'On slow productivity',
                'creator' => 'Cal Newport', 'platform' => 'Substack',
                'kind' => 'article', 'status' => 'ready',
                'collection' => 'Things to read Sunday',
                'body_text' => 'Choose fewer active projects. Set a sustainable pace and give important work time to develop.',
                'excerpt' => 'Doing fewer things, at a natural pace, with a bias toward quality.',
                'tags' => ['focus'],
            ],
            [
                'url' => 'https://instagram.com/p/spice-routes',
                'title' => 'Spice routes of Zanzibar: a visual guide',
                'creator' => '@zanzibar.kitchen', 'platform' => 'Instagram',
                'kind' => 'image', 'status' => 'ready',
                'collection' => 'Things to read Sunday',
                'tags' => ['food', 'history'],
            ],
            [
                'url' => 'https://open.spotify.com/episode/night-sky',
                'title' => 'Astronomy for everyone: reading the night sky',
                'creator' => 'Sky Notes Podcast', 'platform' => 'Spotify',
                'kind' => 'audio', 'status' => 'link_only',
                'failure_reason' => 'Spotify streams are DRM-protected, so only the details were kept.',
                'duration_seconds' => 47 * 60,
                'tags' => ['astronomy'],
            ],
            [
                'url' => 'https://example.com/unreachable',
                'title' => 'Saved from example.com',
                'creator' => 'Unknown', 'platform' => 'Example',
                'kind' => 'article', 'status' => 'failed',
                'failure_reason' => 'The source could not be reached. Check the link and try again.',
                'tags' => [],
            ],
        ];

        foreach ($items as $index => $row) {
            $tags = $row['tags'] ?? [];
            unset($row['tags']);

            $attributes = [
                ...$row,
                'user_id' => $this->demo->id,
                'media_object_id' => null,
                'size_bytes' => null,
                'media_delivered_at' => null,
                'source_type' => 'link',
                'quality' => 'auto',
                'license' => 'CC BY-NC-SA 4.0',
                'provenance_verified' => true,
                'captured_at' => now()->subDays(20 - $index * 3),
                'fetched_at' => $row['status'] === 'failed' ? null : now()->subDays(20 - $index * 3),
                'collection_id' => isset($row['collection']) ? $collections[$row['collection']] : null,
            ];
            unset($attributes['collection']);

            $item = SavedItem::updateOrCreate(
                ['user_id' => $this->demo->id, 'url' => $row['url']],
                $attributes,
            );

            $ids = [];
            foreach ($tags as $name) {
                $ids[] = Tag::firstOrCreate(['user_id' => $this->demo->id, 'name' => $name])->id;
            }
            $item->tags()->sync($ids);
        }
    }

    private function seedCommunities(): void
    {
        $categories = [];
        foreach (['Science', 'Technology', 'Languages', 'Arts', 'Business'] as $name) {
            $categories[$name] = CommunityCategory::firstOrCreate(
                ['name' => $name],
                ['description' => "Curated rooms for {$name}."],
            )->id;
        }

        $rows = [
            ['name' => 'Physics Learners', 'category' => 'Science', 'visibility' => 'approval', 'description' => 'Self-taught physics, from classical mechanics to quantum. Beginners welcome.', 'membership' => 'member'],
            ['name' => 'Astro Nights', 'category' => 'Science', 'visibility' => 'invite_only', 'description' => 'Stargazing guides, telescope tips and the stories behind the sky.', 'membership' => null],
            ['name' => 'Web Craft', 'category' => 'Technology', 'visibility' => 'approval', 'description' => 'Frontend, accessibility and the craft of building for the web.', 'membership' => 'member'],
            ['name' => 'Kiswahili Circle', 'category' => 'Languages', 'visibility' => 'approval', 'description' => 'Practice Swahili together with podcasts, songs and short stories.', 'membership' => 'requested'],
            ['name' => 'Sketchbook Club', 'category' => 'Arts', 'visibility' => 'approval', 'description' => 'Drawing references, tutorials and weekly prompts.', 'membership' => null],
            ['name' => 'Founders Reading Room', 'category' => 'Business', 'visibility' => 'invite_only', 'description' => 'Essays and talks on starting and running small companies.', 'membership' => null],
        ];

        // A small set of fellow learners so member counts are real, not faked.
        $learners = [];
        for ($i = 1; $i <= 12; $i++) {
            $learners[] = User::firstOrCreate(
                ['email' => "learner{$i}@madini.demo"],
                ['name' => "Learner {$i}", 'password' => Hash::make('madini-demo-123')],
            );
        }

        foreach ($rows as $index => $row) {
            $community = Community::firstOrCreate(
                ['category_id' => $categories[$row['category']], 'name' => $row['name']],
                [
                    'description' => $row['description'],
                    'visibility' => $row['visibility'],
                    'created_by' => $this->demo->id,
                ],
            );
            // Keep visibility in sync on re-seed.
            $community->update(['visibility' => $row['visibility']]);

            if ($row['membership'] !== null) {
                CommunityMembership::updateOrCreate(
                    ['community_id' => $community->id, 'user_id' => $this->demo->id],
                    ['status' => $row['membership']],
                );
            }

            // Give each room a different, plausible population.
            $take = 3 + ($index * 2) % 9;
            foreach (array_slice($learners, 0, $take) as $learner) {
                CommunityMembership::updateOrCreate(
                    ['community_id' => $community->id, 'user_id' => $learner->id],
                    ['status' => 'member'],
                );
            }
        }
    }

    private function seedShelves(): void
    {
        // Earlier demo builds assigned mixed resources positionally. Rename those
        // exact fixtures without removing anyone's lessons, progress, or notes.
        $legacyShelves = [
            ['Quantum mechanics, gently', 'From the double-slit experiment to entanglement, without the heavy maths.', 'Library sampler', 'Try four examples from the demo library.'],
            ['Everyday Swahili', 'Greetings, markets and small talk, one short lesson a day.', 'Three library examples', 'Sample a lecture, a podcast lesson, and a PDF.'],
            ['Design systems from scratch', 'Tokens, components and documentation that teams actually use.', 'Two learning formats', 'Try a video resource and a podcast lesson.'],
        ];
        foreach ($legacyShelves as [$title, $description, $replacement, $replacementDescription]) {
            LearningPath::where('user_id', $this->demo->id)
                ->where('title', $title)
                ->where('description', $description)
                ->update(['title' => $replacement, 'description' => $replacementDescription]);
        }

        $items = SavedItem::where('user_id', $this->demo->id)->get()->keyBy('url');

        $shelves = [
            [
                'title' => 'Biology essentials',
                'description' => 'Follow photosynthesis from light reactions to carbon fixation.',
                'visibility' => 'public',
                'subject' => 'Biology',
                'urls' => ['https://www.youtube.com/watch?v=photosynthesis', 'https://arxiv.org/abs/rubisco-review'],
                'completed' => 1,
            ],
            [
                'title' => 'Kiswahili at the market',
                'description' => 'Practice greetings, prices, and everyday market phrases.',
                'visibility' => 'private',
                'subject' => 'Languages',
                'urls' => ['https://podcasts.apple.com/jifunze-kiswahili/12'],
                'completed' => 0,
            ],
            [
                'title' => 'Sustainable study habits',
                'description' => 'Set a study pace you can maintain.',
                'visibility' => 'private',
                'subject' => 'Study skills',
                'urls' => ['https://calnewport.substack.com/slow-productivity'],
                'completed' => 0,
            ],
        ];

        foreach ($shelves as $row) {
            $path = LearningPath::firstOrCreate(
                ['user_id' => $this->demo->id, 'title' => $row['title']],
                [
                    'description' => $row['description'],
                    'subject' => $row['subject'],
                    'level' => 'beginner',
                    'visibility' => $row['visibility'],
                    'license' => 'CC BY-NC-SA 4.0',
                    'estimated_minutes' => 120,
                ],
            );
            $path->update(['visibility' => $row['visibility']]);

            $enrollment = Enrollment::firstOrCreate(
                ['learning_path_id' => $path->id, 'user_id' => $this->demo->id],
                ['status' => 'active', 'enrolled_at' => now()->subDays(10)],
            );

            $lessons = [];
            foreach ($row['urls'] as $index => $url) {
                $saved = $items->get($url);
                if ($saved === null) {
                    continue;
                }
                $position = $index + 1;
                $lessons[] = LearningPathItem::firstOrCreate(
                    ['learning_path_id' => $path->id, 'saved_item_id' => $saved->id],
                    ['position' => $position, 'instruction' => 'Work through this lesson, then take a note.'],
                );
            }

            foreach ($lessons as $index => $lesson) {
                if ($index < $row['completed']) {
                    LessonProgress::updateOrCreate(
                        ['enrollment_id' => $enrollment->id, 'learning_path_item_id' => $lesson->id],
                        ['status' => 'completed', 'completed_at' => now()->subDays(5 - $index)],
                    );
                }
            }
        }
    }
}
