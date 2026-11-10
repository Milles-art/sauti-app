<?php

namespace Database\Seeders;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Fills each post with comment bodies matching its seeded `comments` count.
 *
 * The reference export ships comment counts but no comment text, so the
 * list view would otherwise contradict the badge. Seeding rows keeps the
 * invariant "badge count == list length", which create/delete then preserve.
 */
class CommentSeeder extends Seeder
{
    /** Demo accounts for the seeded commenters; password is sauti-demo-123. */
    private const DEMO_USERS = [
        'Zawadi Kileo' => 'zawadi@sauti.demo',
        'Neema Otieno' => 'neema@sauti.demo',
        'Juma Mwakalinga' => 'juma@sauti.demo',
        'Amina Said' => 'amina@sauti.demo',
        'Tuko Cheruiyot' => 'tuko@sauti.demo',
        'Mbali Njeri' => 'mbali@sauti.demo',
    ];

    private const PHRASES = [
        'This stopped me mid-scroll. Beautiful work.',
        'More of this, please.',
        'The light in this shot is unreal.',
        'Saving this for later.',
        '{category} done right.',
        '@{handle} never misses.',
        'I felt this one. Thank you for sharing.',
        'Where was this taken? The colours are incredible.',
        'This is why I open Sauti every morning.',
        'Sharing this with my sister — she will love it.',
        'The sound and picture are so clean together.',
        'Straight to my library.',
        'Golden hour never gets old.',
        'Every detail here is intentional. Respect.',
        'Third time watching this today.',
        'The Mara always delivers.',
        'Who else got chills?',
        'This deserves way more reach.',
        'Calm, wide, warm — exactly.',
        'Loved the #{tag} angle on this.',
    ];

    /**
     * Seed one comment row per unit of each post's displayed count.
     */
    public function run(): void
    {
        if (! Post::exists()) {
            return;
        }

        $userIds = [];

        foreach (self::DEMO_USERS as $name => $email) {
            $userIds[] = User::firstOrCreate(['email' => $email], [
                'name' => $name,
                'password' => Hash::make('sauti-demo-123'),
                'email_verified_at' => now(),
            ])->id;
        }

        $rows = [];

        foreach (Post::with('author')->get()->values() as $index => $post) {
            $count = (int) $post->comments;

            if ($count === 0 || Comment::where('post_id', $post->id)->exists()) {
                continue;
            }

            $start = $post->date->getTimestamp();
            $end = now()->getTimestamp() - 60;
            $step = max(1, ($end - $start) / ($count + 1));
            $fills = [
                '{category}' => $post->category ?? 'story',
                '{handle}' => $post->handle,
                '{tag}' => $post->tags[0] ?? $post->category ?? 'sauti',
                '{name}' => $post->author?->name ?? 'a creator',
            ];

            for ($i = 0; $i < $count; $i++) {
                $timestamp = date('Y-m-d H:i:s', $start + (int) round($step * ($i + 1)));

                $rows[] = [
                    'user_id' => $userIds[($index * 3 + $i) % count($userIds)],
                    'post_id' => $post->id,
                    'body' => str_replace(
                        array_keys($fills),
                        array_values($fills),
                        self::PHRASES[($index * 5 + $i) % count(self::PHRASES)],
                    ),
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ];
            }
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('comments')->insert($chunk);
        }

        $this->command?->info(sprintf('Seeded %d comments across %d demo accounts.', count($rows), count($userIds)));
    }
}
