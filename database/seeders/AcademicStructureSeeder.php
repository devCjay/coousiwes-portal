<?php

namespace Database\Seeders;

use App\Models\AcademicLevel;
use App\Models\AcademicSession;
use App\Models\AppSetting;
use App\Models\AssessmentRubricItem;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Notice;
use Illuminate\Database\Seeder;

class AcademicStructureSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->siwesFaculties() as $facultyData) {
            $faculty = Faculty::query()->firstOrCreate(
                ['code' => $facultyData['code']],
                ['name' => $facultyData['name'], 'is_active' => true],
            );

            foreach ($facultyData['departments'] as $departmentData) {
                Department::query()->firstOrCreate(
                    ['faculty_id' => $faculty->id, 'code' => $departmentData['code']],
                    ['name' => $departmentData['name'], 'is_active' => true],
                );
            }
        }

        foreach ([200, 300, 400, 500, 600] as $level) {
            AcademicLevel::query()->firstOrCreate(
                ['level' => $level],
                ['name' => "{$level}L", 'is_active' => true],
            );
        }

        $session = AcademicSession::query()->firstOrCreate(
            ['name' => '2026/2027'],
            [
                'starts_on' => '2026-09-01',
                'ends_on' => '2027-08-31',
                'is_active' => true,
            ],
        );
        if ($session->wasRecentlyCreated) {
            $session->activate();
        }

        foreach ($this->settings() as $setting) {
            AppSetting::query()->firstOrCreate(
                ['key' => $setting['key']],
                $setting,
            );
        }

        foreach ($this->rubricItems() as $rubricItem) {
            AssessmentRubricItem::query()->firstOrCreate(
                ['name' => $rubricItem['name']],
                $rubricItem,
            );
        }

        foreach ($this->notices() as $notice) {
            Notice::query()->firstOrCreate(
                ['title' => $notice['title']],
                $notice,
            );
        }
    }

    /**
     * @return array<int, array{code: string, name: string, departments: array<int, array{code: string, name: string}>}>
     */
    private function siwesFaculties(): array
    {
        return [
            [
                'code' => 'AGRIC',
                'name' => 'Faculty of Agricultural Science',
                'departments' => [
                    ['code' => 'AGE', 'name' => 'Agric Economics & Extension'],
                    ['code' => 'ANS', 'name' => 'Animal Science'],
                    ['code' => 'CRS', 'name' => 'Crop Science'],
                    ['code' => 'FSH', 'name' => 'Fishery'],
                    ['code' => 'FST', 'name' => 'Food Science and Tech'],
                    ['code' => 'SOS', 'name' => 'Soil Science'],
                ],
            ],
            [
                'code' => 'ART',
                'name' => 'Faculty of Art',
                'departments' => [
                    ['code' => 'MUS', 'name' => 'Music'],
                    ['code' => 'THA', 'name' => 'Theater Art'],
                ],
            ],
            [
                'code' => 'BMS',
                'name' => 'Faculty of Basic Medical Science',
                'departments' => [
                    ['code' => 'ANA', 'name' => 'Anatomy'],
                    ['code' => 'PHY', 'name' => 'Physiology'],
                ],
            ],
            [
                'code' => 'EDU',
                'name' => 'Faculty of Education',
                'departments' => [
                    ['code' => 'VED', 'name' => 'Vocational Education'],
                    ['code' => 'SED', 'name' => 'Science Education'],
                ],
            ],
            [
                'code' => 'ENG',
                'name' => 'Faculty of Engineering',
                'departments' => [
                    ['code' => 'CVE', 'name' => 'Civil Engineering'],
                    ['code' => 'CHE', 'name' => 'Chemical Engineering'],
                    ['code' => 'EEE', 'name' => 'Electrical/Electronic Engineering'],
                    ['code' => 'MEE', 'name' => 'Mechanical Engineering'],
                ],
            ],
            [
                'code' => 'ENV',
                'name' => 'Faculty of Environmental Sciences',
                'departments' => [
                    ['code' => 'ARC', 'name' => 'Architecture'],
                    ['code' => 'EMT', 'name' => 'Environmental Management'],
                    ['code' => 'ESM', 'name' => 'Estate Management'],
                    ['code' => 'URP', 'name' => 'Urban and Regional Planning'],
                ],
            ],
            [
                'code' => 'MGT',
                'name' => 'Faculty of Management Sciences',
                'departments' => [
                    ['code' => 'ACC', 'name' => 'Accountancy'],
                ],
            ],
            [
                'code' => 'NAT',
                'name' => 'Faculty of Natural Science',
                'departments' => [
                    ['code' => 'BCH', 'name' => 'Biochemistry'],
                    ['code' => 'BIS', 'name' => 'Biological Science'],
                    ['code' => 'MCB', 'name' => 'Microbiology'],
                ],
            ],
            [
                'code' => 'PHR',
                'name' => 'Faculty of Pharmaceutical Sciences',
                'departments' => [
                    ['code' => 'CPM', 'name' => 'Clinical Pharmacy and Pharmacy Management'],
                    ['code' => 'PPT', 'name' => 'Pharmaceutics and Pharmaceutical Technology'],
                    ['code' => 'PMB', 'name' => 'Pharmaceutical Microbiology and Biotechnology'],
                    ['code' => 'PGT', 'name' => 'Pharmacognosy and Traditional Medicines'],
                    ['code' => 'PTO', 'name' => 'Pharmacology and Toxicology'],
                ],
            ],
            [
                'code' => 'PHYSCI',
                'name' => 'Faculty of Physical Sciences',
                'departments' => [
                    ['code' => 'CSC', 'name' => 'Computer Science'],
                    ['code' => 'GEO', 'name' => 'Geology'],
                    ['code' => 'IPH', 'name' => 'Industrial Physics'],
                    ['code' => 'MTH', 'name' => 'Mathematics'],
                    ['code' => 'PIC', 'name' => 'Pure and Industrial Chemistry'],
                    ['code' => 'STA', 'name' => 'Statistics'],
                ],
            ],
            [
                'code' => 'SOC',
                'name' => 'Faculty of Social Sciences',
                'departments' => [
                    ['code' => 'LIS', 'name' => 'Library Science and Information Tech.'],
                ],
            ],
        ];
    }

    /**
     * @return array<int, array{group: string, key: string, value: mixed, type: string, is_public: bool}>
     */
    private function settings(): array
    {
        return [
            ['group' => 'site', 'key' => 'site.name', 'value' => 'COOU SIWES Portal', 'type' => 'string', 'is_public' => true],
            ['group' => 'site', 'key' => 'site.welcome.enabled', 'value' => true, 'type' => 'boolean', 'is_public' => true],
            ['group' => 'site', 'key' => 'site.welcome.title', 'value' => 'Welcome to COOU SIWES', 'type' => 'string', 'is_public' => true],
            ['group' => 'site', 'key' => 'site.welcome.message', 'value' => 'Access your industrial training portal, follow official notices, and continue your SIWES workflow securely.', 'type' => 'string', 'is_public' => true],
            ['group' => 'site', 'key' => 'site.welcome.duration_seconds', 'value' => 6, 'type' => 'integer', 'is_public' => true],
            ['group' => 'academic', 'key' => 'academic.active_session', 'value' => '2026/2027', 'type' => 'string', 'is_public' => false],
            ['group' => 'payment', 'key' => 'payment.provider', 'value' => 'korapay', 'type' => 'string', 'is_public' => false],
            ['group' => 'otp', 'key' => 'otp.ttl_minutes', 'value' => 10, 'type' => 'integer', 'is_public' => false],
            ['group' => 'upload', 'key' => 'upload.max_mb', 'value' => 5, 'type' => 'integer', 'is_public' => false],
            ['group' => 'theme', 'key' => 'theme.default_mode', 'value' => 'system', 'type' => 'string', 'is_public' => true],
            ['group' => 'notifications', 'key' => 'notifications.push_enabled', 'value' => true, 'type' => 'boolean', 'is_public' => false],
            ['group' => 'system', 'key' => 'system.maintenance_mode', 'value' => false, 'type' => 'boolean', 'is_public' => false],
            ['group' => 'system', 'key' => 'student.show_supervisors', 'value' => false, 'type' => 'boolean', 'is_public' => false, 'description' => 'Allow students to view their assigned supervisor name and phone number.'],
            ['group' => 'late_registration', 'key' => 'late_registration.enabled', 'value' => false, 'type' => 'boolean', 'is_public' => true, 'description' => 'Allow public late registration submissions.'],
            ['group' => 'late_registration', 'key' => 'late_registration.title', 'value' => 'Late Registration Is Open', 'type' => 'string', 'is_public' => true],
            ['group' => 'late_registration', 'key' => 'late_registration.message', 'value' => 'Submit your details and payment receipt for SIWES late registration review.', 'type' => 'string', 'is_public' => true],
            ['group' => 'late_registration', 'key' => 'late_registration.button_text', 'value' => 'Register Now', 'type' => 'string', 'is_public' => true],
        ];
    }

    /**
     * @return array<int, array{name: string, description: string, max_score: int, weight: int, sort_order: int, is_active: bool}>
     */
    private function rubricItems(): array
    {
        return [
            [
                'name' => 'Student Present',
                'description' => 'Student availability for assessment during SIWES supervision.',
                'max_score' => 5,
                'weight' => 1,
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'name' => 'Relevance of IT Placement',
                'description' => 'Relevance of the student placement to the student course of study.',
                'max_score' => 4,
                'weight' => 1,
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'name' => 'Theory',
                'description' => 'Understanding of theoretical concepts related to the attachment.',
                'max_score' => 3,
                'weight' => 1,
                'sort_order' => 3,
                'is_active' => true,
            ],
            [
                'name' => 'Practical',
                'description' => 'Practical skill application and workplace task execution.',
                'max_score' => 10,
                'weight' => 1,
                'sort_order' => 4,
                'is_active' => true,
            ],
            [
                'name' => 'Logbook Completion',
                'description' => 'Completeness and quality of logbook entries.',
                'max_score' => 5,
                'weight' => 1,
                'sort_order' => 5,
                'is_active' => true,
            ],
            [
                'name' => 'Form 8 Completion and Signature',
                'description' => 'Completion and signature status of SIWES Form 8.',
                'max_score' => 5,
                'weight' => 1,
                'sort_order' => 6,
                'is_active' => true,
            ],
            [
                'name' => 'Conduct',
                'description' => 'Student conduct, discipline, and workplace attitude.',
                'max_score' => 3,
                'weight' => 1,
                'sort_order' => 7,
                'is_active' => true,
            ],
            [
                'name' => "Company Supervisor's Remark",
                'description' => "Company supervisor's assessment remark score.",
                'max_score' => 5,
                'weight' => 1,
                'sort_order' => 8,
                'is_active' => true,
            ],
        ];
    }

    /**
     * @return array<int, array{title: string, body: string, audience: string, tone: string, is_pinned: bool, published_at: string}>
     */
    private function notices(): array
    {
        return [
            [
                'title' => 'SIWES student portal is open',
                'body' => 'Students can sign in to complete profile details, review activation status, and continue SIWES registration requirements.',
                'audience' => 'students',
                'tone' => 'success',
                'is_pinned' => true,
                'published_at' => now()->subDay()->toDateTimeString(),
            ],
            [
                'title' => 'Supervisor assessment workspace',
                'body' => 'Supervisors should monitor assigned students and submit assessments through the supervisor portal when field reports are due.',
                'audience' => 'supervisors',
                'tone' => 'info',
                'is_pinned' => false,
                'published_at' => now()->subHours(8)->toDateTimeString(),
            ],
        ];
    }
}
