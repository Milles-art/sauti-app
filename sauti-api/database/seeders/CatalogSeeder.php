<?php

namespace Database\Seeders;

use App\Models\CatalogItem;
use App\Models\LearningPath;
use App\Models\LibraryEvent;
use App\Models\Publication;
use App\Models\SavedItem;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Seeds a real, subject-arranged catalog from free and openly licensed sources.
 *
 * Nothing copyrighted is stored. Courses are kept as credited links to their
 * free provider. Books are 'online' — a short public-domain excerpt is searchable
 * in the library, and the full text opens at the free reader.
 */
class CatalogSeeder extends Seeder
{
    private User $curator;

    public function run(): void
    {
        $this->curator = User::firstOrCreate(
            ['email' => 'catalog@sauti.demo'],
            ['name' => 'Madini Library', 'password' => Hash::make(Str::random(40))],
        );

        foreach ($this->catalog() as $genre) {
            $parent = Subject::updateOrCreate(
                ['slug' => Str::slug($genre['name'])],
                ['name' => $genre['name'], 'icon' => $genre['icon'], 'sort_order' => $genre['order'], 'description' => $genre['description'] ?? null],
            );

            foreach ($genre['subjects'] as $index => $entry) {
                $subject = Subject::updateOrCreate(
                    ['slug' => Str::slug($entry['name'])],
                    [
                        'name' => $entry['name'],
                        'parent_id' => $parent->id,
                        'sort_order' => $index,
                        'description' => $entry['description'] ?? null,
                        'icon' => $entry['icon'] ?? null,
                    ],
                );

                $this->seedSubject($subject, $entry);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function seedSubject(Subject $subject, array $entry): void
    {
        $path = LearningPath::updateOrCreate(
            ['title' => $entry['shelf'], 'user_id' => $this->curator->id],
            [
                'description' => $entry['shelf_description'] ?? $subject->description,
                'subject' => $subject->name,
                'subject_id' => $subject->id,
                'level' => $entry['level'] ?? 'beginner',
                'license' => $entry['license'] ?? 'CC BY-NC-SA 4.0',
                'estimated_minutes' => $entry['minutes'] ?? null,
                'visibility' => 'public',
            ],
        );

        foreach ($entry['items'] as $position => $row) {
            $item = SavedItem::firstOrCreate(
                ['user_id' => $this->curator->id, 'url' => $row['url']],
                [
                    'title' => $row['title'],
                    'creator' => $row['creator'],
                    'platform' => $row['platform'],
                    'kind' => $row['kind'] ?? 'article',
                    'license' => $row['license'] ?? ($entry['license'] ?? null),
                    'source_type' => 'link',
                    'status' => 'link_only',
                    'failure_reason' => 'Kept as a credited link. The material is free at the source and was not copied here.',
                    'excerpt' => $row['excerpt'] ?? null,
                    'body_text' => $row['excerpt'] ?? null,
                    'thumbnail' => $row['thumbnail'] ?? $this->thumbnail($subject->slug),
                    'duration_seconds' => $row['duration'] ?? null,
                    'provenance_verified' => true,
                    'attribution' => $row['creator'].' · '.$row['platform'].' · '.$row['url'],
                    'captured_at' => now(),
                    'fetched_at' => now(),
                ],
            );

            CatalogItem::updateOrCreate(
                ['saved_item_id' => $item->id],
                [
                    'subject_id' => $subject->id,
                    'reading_mode' => $row['reading_mode'] ?? 'download',
                    'reader_url' => $row['reader_url'] ?? null,
                    'catalog_excerpt' => $row['excerpt'] ?? null,
                ],
            );

            // Keep catalog covers varied and in sync on re-seed.
            $item->update(['thumbnail' => $row['thumbnail'] ?? $this->thumbnail($subject->slug)]);

            $path->items()->firstOrCreate(
                ['saved_item_id' => $item->id],
                ['position' => $position + 1, 'instruction' => $row['instruction'] ?? null],
            );
        }

        // Already enrolled as the owner; the event also feeds retrieval stats.
        LibraryEvent::firstOrCreate([
            'user_id' => $this->curator->id,
            'saved_item_id' => null,
            'event' => LibraryEvent::SAVE,
            'platform' => 'Madini Library',
            'reason_code' => 'catalog:'.$subject->slug,
        ]);

        Publication::updateOrCreate(
            [
                'user_id' => $this->curator->id,
                'saved_item_id' => null,
                'source_url' => rtrim((string) config('app.public_url'), '/').'/learn/'.$path->id,
            ],
            [
                'title' => $path->title,
                'note' => 'A free, credited path through '.$subject->name.'. Open it to follow the lessons in order.',
                'platform' => 'Madini',
                'creator' => $this->curator->name,
                'license' => $path->license,
                'share_policy' => 'credit',
                'thumbnail' => $path->items()->with('savedItem')->first()?->savedItem?->thumbnail,
            ],
        );
    }

    private function thumbnail(string $key): string
    {
        $images = [
            '/images/084af2c2a0c2.jpg', '/images/2374cd372238.jpg',
            '/images/2f7749ee6a49.jpg', '/images/4d17acbddeac.jpg',
            '/images/65219d6175d0.jpg', '/images/79a4a988c590.jpg',
            '/images/8c8dc3e4e9fe.jpg', '/images/9248860e490d.jpg',
            '/images/c096686cd2d7.jpg', '/images/c76432aa57e3.jpg',
            '/images/d11d37e3adbc.jpg', '/images/e458c108cf69.jpg',
            '/images/ed756e420e15.jpg',
        ];

        return $images[crc32($key) % count($images)];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function catalog(): array
    {
        return [
            [
                'name' => 'Science', 'icon' => 'Atom', 'order' => 1,
                'description' => 'The natural world, from cells to galaxies.',
                'subjects' => [
                    [
                        'name' => 'Biology', 'icon' => 'Dna', 'level' => 'beginner',
                        'description' => 'Life, from molecules to ecosystems.', 'shelf' => 'Biology: from cells to organisms', 'minutes' => 900,
                        'items' => [
                            ['title' => 'Introductory Biology', 'creator' => 'MIT OpenCourseWare', 'platform' => 'MIT OCW', 'url' => 'https://ocw.mit.edu/courses/7-014-introductory-biology-spring-2005/', 'kind' => 'video', 'license' => 'CC BY-NC-SA 4.0', 'instruction' => 'Start here: the fundamentals of living systems.', 'excerpt' => 'An introduction to the molecular and cellular basis of life, genetics, and evolution.'],
                            ['title' => 'Biology 2e — Open Textbook', 'creator' => 'OpenStax', 'platform' => 'OpenStax', 'url' => 'https://openstax.org/details/books/biology-2e', 'kind' => 'pdf', 'license' => 'CC BY 4.0', 'reading_mode' => 'online', 'reader_url' => 'https://openstax.org/details/books/biology-2e', 'instruction' => 'Read the chapters alongside the lectures.', 'excerpt' => 'A peer-reviewed, openly licensed biology textbook covering cell structure, genetics, evolution and ecology.'],
                            ['title' => 'Biology textbooks and readings', 'creator' => 'LibreTexts', 'platform' => 'LibreTexts', 'url' => 'https://bio.libretexts.org/', 'kind' => 'article', 'license' => 'CC BY 4.0', 'reading_mode' => 'online', 'reader_url' => 'https://bio.libretexts.org/', 'instruction' => 'Use this as your reference shelf.', 'excerpt' => 'An open library of biology textbooks, lab manuals and interactive modules.'],
                            ['title' => 'The Origin of Species', 'creator' => 'Charles Darwin', 'platform' => 'Project Gutenberg', 'url' => 'https://www.gutenberg.org/ebooks/2009', 'kind' => 'text', 'license' => 'Public domain', 'reading_mode' => 'online', 'reader_url' => 'https://www.gutenberg.org/ebooks/2009', 'instruction' => 'Read the primary source on evolution.', 'excerpt' => 'On the Origin of Species by Means of Natural Selection. A public-domain classic, read online free.'],
                        ],
                    ],
                    [
                        'name' => 'Physics', 'icon' => 'Orbit', 'level' => 'beginner',
                        'description' => 'Motion, forces, energy and matter.', 'shelf' => 'Physics: the basics', 'minutes' => 780,
                        'items' => [
                            ['title' => 'Classical Mechanics', 'creator' => 'MIT OpenCourseWare', 'platform' => 'MIT OCW', 'url' => 'https://ocw.mit.edu/courses/8-01-classical-mechanics-fall-1999/', 'kind' => 'video', 'license' => 'CC BY-NC-SA 4.0', 'instruction' => 'The core lecture sequence.', 'excerpt' => 'Kinematics, Newton’s laws, energy, momentum and rotation.'],
                            ['title' => 'University Physics Volume 1', 'creator' => 'OpenStax', 'platform' => 'OpenStax', 'url' => 'https://openstax.org/details/books/university-physics-volume-1', 'kind' => 'pdf', 'license' => 'CC BY 4.0', 'reading_mode' => 'online', 'reader_url' => 'https://openstax.org/details/books/university-physics-volume-1', 'instruction' => 'Read the mechanics chapters.', 'excerpt' => 'An open textbook on mechanics, sound and oscillation.'],
                            ['title' => 'Physics library', 'creator' => 'LibreTexts', 'platform' => 'LibreTexts', 'url' => 'https://phys.libretexts.org/', 'kind' => 'article', 'license' => 'CC BY 4.0', 'reading_mode' => 'online', 'reader_url' => 'https://phys.libretexts.org/', 'instruction' => 'Explore the open physics bookshelf.', 'excerpt' => 'Open textbooks and interactive physics resources.'],
                        ],
                    ],
                    [
                        'name' => 'Chemistry', 'icon' => 'FlaskConical', 'level' => 'beginner',
                        'description' => 'Matter, reactions and bonding.', 'shelf' => 'Chemistry foundations', 'minutes' => 640,
                        'items' => [
                            ['title' => 'Introduction to Solid State Chemistry', 'creator' => 'MIT OpenCourseWare', 'platform' => 'MIT OCW', 'url' => 'https://ocw.mit.edu/courses/3-091-introduction-to-solid-state-chemistry-spring-2018/', 'kind' => 'video', 'license' => 'CC BY-NC-SA 4.0', 'instruction' => 'Structure and bonding in solids.', 'excerpt' => 'Atomic structure, bonding and the properties of materials.'],
                            ['title' => 'Chemistry library', 'creator' => 'LibreTexts', 'platform' => 'LibreTexts', 'url' => 'https://chem.libretexts.org/', 'kind' => 'article', 'license' => 'CC BY 4.0', 'reading_mode' => 'online', 'reader_url' => 'https://chem.libretexts.org/', 'instruction' => 'Your open chemistry reference.', 'excerpt' => 'Open textbooks covering general, organic and physical chemistry.'],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Mathematics', 'icon' => 'Sigma', 'order' => 2,
                'description' => 'Patterns, structure and proof.',
                'subjects' => [
                    [
                        'name' => 'Linear Algebra', 'icon' => 'Grid3x3', 'level' => 'intermediate',
                        'description' => 'Vectors, matrices and linear maps.', 'shelf' => 'Linear Algebra 18.06', 'minutes' => 1200,
                        'items' => [
                            ['title' => 'Linear Algebra', 'creator' => 'Prof. Gilbert Strang, MIT', 'platform' => 'MIT OCW', 'url' => 'https://ocw.mit.edu/courses/18-06-linear-algebra-spring-2010/', 'kind' => 'video', 'license' => 'CC BY-NC-SA 4.0', 'instruction' => 'Watch the lectures in order.', 'excerpt' => 'Matrix theory, vector spaces, determinants, eigenvalues and applications.'],
                            ['title' => 'Mathematics library', 'creator' => 'LibreTexts', 'platform' => 'LibreTexts', 'url' => 'https://math.libretexts.org/', 'kind' => 'article', 'license' => 'CC BY 4.0', 'reading_mode' => 'online', 'reader_url' => 'https://math.libretexts.org/', 'instruction' => 'Use for extra worked examples.', 'excerpt' => 'Open textbooks from arithmetic through advanced mathematics.'],
                        ],
                    ],
                    [
                        'name' => 'Calculus', 'icon' => 'FunctionSquare', 'level' => 'beginner',
                        'description' => 'Limits, derivatives and integrals.', 'shelf' => 'Calculus I', 'minutes' => 840,
                        'items' => [
                            ['title' => 'Calculus Volume 1', 'creator' => 'OpenStax', 'platform' => 'OpenStax', 'url' => 'https://openstax.org/details/books/calculus-volume-1', 'kind' => 'pdf', 'license' => 'CC BY 4.0', 'reading_mode' => 'online', 'reader_url' => 'https://openstax.org/details/books/calculus-volume-1', 'instruction' => 'Read chapters 2–5 first.', 'excerpt' => 'An open textbook on limits, derivatives, integration and applications.'],
                            ['title' => 'Calculus Made Easy', 'creator' => 'Silvanus P. Thompson', 'platform' => 'Project Gutenberg', 'url' => 'https://www.gutenberg.org/ebooks/33283', 'kind' => 'text', 'license' => 'Public domain', 'reading_mode' => 'online', 'reader_url' => 'https://www.gutenberg.org/ebooks/33283', 'instruction' => 'A gentler classical introduction.', 'excerpt' => 'One of the most readable introductions to the calculus, now in the public domain.'],
                            ['title' => 'Khan Academy: Calculus', 'creator' => 'Khan Academy', 'platform' => 'Khan Academy', 'url' => 'https://www.khanacademy.org/math/calculus-1', 'kind' => 'video', 'license' => 'CC BY-NC-SA 3.0', 'reading_mode' => 'online', 'reader_url' => 'https://www.khanacademy.org/math/calculus-1', 'instruction' => 'Practice problems after each chapter.', 'excerpt' => 'Free video lessons and exercises covering differential and integral calculus.'],
                        ],
                    ],
                    [
                        'name' => 'Statistics', 'icon' => 'ChartNoAxesCombined', 'level' => 'beginner',
                        'description' => 'Data, uncertainty and inference.', 'shelf' => 'Statistics for everyone', 'minutes' => 600,
                        'items' => [
                            ['title' => 'Statistics library', 'creator' => 'LibreTexts', 'platform' => 'LibreTexts', 'url' => 'https://stats.libretexts.org/', 'kind' => 'article', 'license' => 'CC BY 4.0', 'reading_mode' => 'online', 'reader_url' => 'https://stats.libretexts.org/', 'instruction' => 'Follow the introductory statistics book.', 'excerpt' => 'Open textbooks on probability and statistics.'],
                            ['title' => 'Introductory Statistics', 'creator' => 'OpenStax', 'platform' => 'OpenStax', 'url' => 'https://openstax.org/details/books/introductory-statistics-3e', 'kind' => 'pdf', 'license' => 'CC BY 4.0', 'reading_mode' => 'online', 'reader_url' => 'https://openstax.org/details/books/introductory-statistics-3e', 'instruction' => 'Work through the examples.', 'excerpt' => 'A free, peer-reviewed introduction to statistics.'],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Technology', 'icon' => 'Cpu', 'order' => 3,
                'description' => 'Computing, systems and data.',
                'subjects' => [
                    [
                        'name' => 'Computer Science', 'icon' => 'Code2', 'level' => 'intermediate',
                        'description' => 'Algorithms and computation.', 'shelf' => 'Computer Science core', 'minutes' => 1500,
                        'items' => [
                            ['title' => 'Introduction to Algorithms', 'creator' => 'MIT OpenCourseWare', 'platform' => 'MIT OCW', 'url' => 'https://ocw.mit.edu/courses/6-006-introduction-to-algorithms-fall-2011/', 'kind' => 'video', 'license' => 'CC BY-NC-SA 4.0', 'instruction' => 'Lectures plus the problem sets.', 'excerpt' => 'Mathematical modelling of computational problems, algorithms and data structures.'],
                            ['title' => 'Mathematics for Computer Science', 'creator' => 'MIT OpenCourseWare', 'platform' => 'MIT OCW', 'url' => 'https://ocw.mit.edu/courses/6-042j-mathematics-for-computer-science-fall-2010/', 'kind' => 'video', 'license' => 'CC BY-NC-SA 4.0', 'instruction' => 'The discrete maths you need.', 'excerpt' => 'Proofs, induction, graphs, probability and discrete structures.'],
                        ],
                    ],
                    [
                        'name' => 'Data Science', 'icon' => 'Database', 'level' => 'intermediate',
                        'description' => 'Turning data into understanding.', 'shelf' => 'Data Science path', 'minutes' => 900,
                        'items' => [
                            ['title' => 'Data Science: R Basics', 'creator' => 'HarvardX, edX', 'platform' => 'edX', 'url' => 'https://www.edx.org/learn/r-programming/harvard-university-data-science-r-basics', 'kind' => 'video', 'license' => 'Free to audit', 'instruction' => 'Start with data manipulation in R.', 'excerpt' => 'Learn the basics of R for data analysis, visualisation and statistics.'],
                            ['title' => 'Khan Academy: Statistics & probability', 'creator' => 'Khan Academy', 'platform' => 'Khan Academy', 'url' => 'https://www.khanacademy.org/math/statistics-probability', 'kind' => 'video', 'license' => 'CC BY-NC-SA 3.0', 'reading_mode' => 'online', 'reader_url' => 'https://www.khanacademy.org/math/statistics-probability', 'instruction' => 'Build the statistical foundation.', 'excerpt' => 'Free lessons on probability, distributions and inference.'],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Arts & Humanities', 'icon' => 'LibraryBig', 'order' => 4,
                'description' => 'Ideas, stories and human history.',
                'subjects' => [
                    [
                        'name' => 'Literature', 'icon' => 'BookOpen', 'level' => 'beginner',
                        'description' => 'Reading the classics, freely.', 'shelf' => 'Free classics to read online', 'minutes' => 720,
                        'items' => [
                            ['title' => 'Alice’s Adventures in Wonderland', 'creator' => 'Lewis Carroll', 'platform' => 'Project Gutenberg', 'url' => 'https://www.gutenberg.org/ebooks/11', 'kind' => 'text', 'license' => 'Public domain', 'reading_mode' => 'online', 'reader_url' => 'https://www.gutenberg.org/ebooks/11', 'instruction' => 'Read online — no file is stored.', 'excerpt' => 'Alice fell down the rabbit-hole without the least idea what would happen next.'],
                            ['title' => 'Pride and Prejudice', 'creator' => 'Jane Austen', 'platform' => 'Project Gutenberg', 'url' => 'https://www.gutenberg.org/ebooks/1342', 'kind' => 'text', 'license' => 'Public domain', 'reading_mode' => 'online', 'reader_url' => 'https://www.gutenberg.org/ebooks/1342', 'instruction' => 'A public-domain classic.', 'excerpt' => 'It is a truth universally acknowledged, that a single man in possession of a good fortune, must be in want of a wife.'],
                            ['title' => 'Frankenstein', 'creator' => 'Mary Shelley', 'platform' => 'Project Gutenberg', 'url' => 'https://www.gutenberg.org/ebooks/84', 'kind' => 'text', 'license' => 'Public domain', 'reading_mode' => 'online', 'reader_url' => 'https://www.gutenberg.org/ebooks/84', 'instruction' => 'The 1818 text, read online.', 'excerpt' => 'You will rejoice to hear that no disaster has accompanied the commencement of an enterprise which you have regarded with such evil forebodings.'],
                        ],
                    ],
                    [
                        'name' => 'Philosophy', 'icon' => 'Brain', 'level' => 'intermediate',
                        'description' => 'Foundational questions.', 'shelf' => 'Great ideas: philosophy', 'minutes' => 540,
                        'items' => [
                            ['title' => 'The Republic', 'creator' => 'Plato', 'platform' => 'Project Gutenberg', 'url' => 'https://www.gutenberg.org/ebooks/1497', 'kind' => 'text', 'license' => 'Public domain', 'reading_mode' => 'online', 'reader_url' => 'https://www.gutenberg.org/ebooks/1497', 'instruction' => 'Read Book I–II first.', 'excerpt' => 'What is justice? Plato’s foundational dialogue, free to read online.'],
                            ['title' => 'Humanities library', 'creator' => 'LibreTexts', 'platform' => 'LibreTexts', 'url' => 'https://human.libretexts.org/', 'kind' => 'article', 'license' => 'CC BY 4.0', 'reading_mode' => 'online', 'reader_url' => 'https://human.libretexts.org/', 'instruction' => 'Browse the open humanities shelf.', 'excerpt' => 'Open books on philosophy, history, religion and the arts.'],
                        ],
                    ],
                    [
                        'name' => 'History', 'icon' => 'Landmark', 'level' => 'beginner',
                        'description' => 'How we got here.', 'shelf' => 'World history shelf', 'minutes' => 600,
                        'items' => [
                            ['title' => 'Books about history', 'creator' => 'Open Library', 'platform' => 'Open Library', 'url' => 'https://openlibrary.org/subjects/history', 'kind' => 'article', 'license' => 'Free to borrow', 'reading_mode' => 'online', 'reader_url' => 'https://openlibrary.org/subjects/history', 'instruction' => 'Pick a period and borrow free.', 'excerpt' => 'A free public library of history books with online reading.'],
                            ['title' => 'OER History collections', 'creator' => 'OER Commons', 'platform' => 'OER Commons', 'url' => 'https://oercommons.org/curated-collections', 'kind' => 'article', 'license' => 'CC BY-NC-SA 4.0', 'reading_mode' => 'online', 'reader_url' => 'https://oercommons.org/curated-collections', 'instruction' => 'Find openly licensed history materials.', 'excerpt' => 'Curated, openly licensed history resources from educators.'],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Society & Business', 'icon' => 'Users', 'order' => 5,
                'description' => 'How people and economies work.',
                'subjects' => [
                    [
                        'name' => 'Economics', 'icon' => 'TrendingUp', 'level' => 'beginner',
                        'description' => 'Scarcity, markets and choice.', 'shelf' => 'Economics 101', 'minutes' => 720,
                        'items' => [
                            ['title' => 'Principles of Microeconomics', 'creator' => 'MIT OpenCourseWare', 'platform' => 'MIT OCW', 'url' => 'https://ocw.mit.edu/courses/14-01-principles-of-microeconomics-fall-2018/', 'kind' => 'video', 'license' => 'CC BY-NC-SA 4.0', 'instruction' => 'The core lecture series.', 'excerpt' => 'Supply and demand, markets, elasticity and welfare.'],
                            ['title' => 'Principles of Economics', 'creator' => 'OpenStax', 'platform' => 'OpenStax', 'url' => 'https://openstax.org/details/books/principles-economics-3e', 'kind' => 'pdf', 'license' => 'CC BY 4.0', 'reading_mode' => 'online', 'reader_url' => 'https://openstax.org/details/books/principles-economics-3e', 'instruction' => 'Read the micro chapters first.', 'excerpt' => 'A free textbook covering microeconomics and macroeconomics.'],
                        ],
                    ],
                    [
                        'name' => 'Sociology', 'icon' => 'Building2', 'level' => 'beginner',
                        'description' => 'Society and social change.', 'shelf' => 'Understanding society', 'minutes' => 480,
                        'items' => [
                            ['title' => 'Introduction to Sociology', 'creator' => 'OpenStax', 'platform' => 'OpenStax', 'url' => 'https://openstax.org/details/books/introduction-sociology-4e', 'kind' => 'pdf', 'license' => 'CC BY 4.0', 'reading_mode' => 'online', 'reader_url' => 'https://openstax.org/details/books/introduction-sociology-4e', 'instruction' => 'Start with the sociology perspective chapter.', 'excerpt' => 'An open introduction to sociological concepts, methods and institutions.'],
                            ['title' => 'Social Sciences library', 'creator' => 'LibreTexts', 'platform' => 'LibreTexts', 'url' => 'https://socialsci.libretexts.org/', 'kind' => 'article', 'license' => 'CC BY 4.0', 'reading_mode' => 'online', 'reader_url' => 'https://socialsci.libretexts.org/', 'instruction' => 'Explore further topics.', 'excerpt' => 'Open books on sociology, anthropology, psychology and political science.'],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Health & Medicine', 'icon' => 'HeartPulse', 'order' => 6,
                'description' => 'The body, health and care.',
                'subjects' => [
                    [
                        'name' => 'Anatomy & Physiology', 'icon' => 'HeartPulse', 'level' => 'beginner',
                        'description' => 'How the human body works.', 'shelf' => 'The human body', 'minutes' => 900,
                        'items' => [
                            ['title' => 'Anatomy and Physiology', 'creator' => 'OpenStax', 'platform' => 'OpenStax', 'url' => 'https://openstax.org/details/books/anatomy-and-physiology-2e', 'kind' => 'pdf', 'license' => 'CC BY 4.0', 'reading_mode' => 'online', 'reader_url' => 'https://openstax.org/details/books/anatomy-and-physiology-2e', 'instruction' => 'Begin with levels of organisation.', 'excerpt' => 'A free textbook covering structure and function of the human body.'],
                            ['title' => 'The Human Brain', 'creator' => 'MIT OpenCourseWare', 'platform' => 'MIT OCW', 'url' => 'https://ocw.mit.edu/courses/sts-042-the-human-brain-fall-2015/', 'kind' => 'video', 'license' => 'CC BY-NC-SA 4.0', 'instruction' => 'A different view of the brain.', 'excerpt' => 'The human brain from scientific and humanistic perspectives.'],
                        ],
                    ],
                ],
            ],
        ];
    }
}
