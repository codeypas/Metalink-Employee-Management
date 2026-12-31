<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Holiday;
use App\Models\LeaveType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Seeds the reference data every installation needs: departments, leave types and holidays.
 */
class FoundationSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $departments = [
            ['Development', '#063F46', 'Builds and maintains MetaLink products, the CRM platform and client software.'],
            ['Implementation', '#16C7D9', 'Rolls out MetaLink solutions for clients: setup, data migration, training and go-live.'],
            ['Sales', '#C2412C', 'Finds and closes new business, and grows existing accounts.'],
            ['Marketing', '#E0793A', 'Brand, campaigns, content and lead generation.'],
            ['R&D', '#38656B', 'Explores new technology, prototypes and product ideas.'],
        ];

        foreach ($departments as [$name, $color, $description]) {
            Department::query()->updateOrCreate(['slug' => Str::slug($name)], ['name' => $name, 'color' => $color, 'description' => $description]);
        }

        $leaveTypes = [
            ['Annual leave', 'AL', '#16C7D9', 20, true, false, true],
            ['Sick leave', 'SL', '#C2412C', 10, true, true, false],
            ['Casual leave', 'CL', '#E0793A', 6, true, false, false],
            ['Unpaid leave', 'UL', '#38656B', 0, false, false, false],
        ];

        foreach ($leaveTypes as [$name, $code, $color, $quota, $isPaid, $requiresDocument, $carryForward]) {
            LeaveType::query()->updateOrCreate(['code' => $code], [
                'name' => $name,
                'color' => $color,
                'yearly_quota' => $quota,
                'is_paid' => $isPaid,
                'requires_document' => $requiresDocument,
                'carry_forward' => $carryForward,
                'is_active' => true,
            ]);
        }

        // England & Wales bank holidays 2027 (gov.uk/bank-holidays). Admins can edit these in Settings.
        $holidays = [
            ['2027-01-01', "New Year's Day"],
            ['2027-03-26', 'Good Friday'],
            ['2027-03-29', 'Easter Monday'],
            ['2027-05-03', 'Early May bank holiday'],
            ['2027-05-31', 'Spring bank holiday'],
            ['2027-08-30', 'Summer bank holiday'],
            ['2027-12-27', 'Christmas Day (substitute day)'],
            ['2027-12-28', 'Boxing Day (substitute day)'],
        ];

        foreach ($holidays as [$date, $name]) {
            if (! Holiday::query()->whereDate('date', $date)->exists()) {
                Holiday::query()->create(['date' => $date, 'name' => $name, 'is_optional' => false]);
            }
        }
    }
}
