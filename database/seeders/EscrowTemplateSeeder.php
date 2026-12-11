<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Escrow\TransactionTemplate;
use Illuminate\Database\Seeder;

/**
 * Industry transaction templates. One engine, many industries: each
 * template drives the dynamic creation wizard and default milestones.
 */
class EscrowTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $templates = [
            [
                'code' => 'ECOMMERCE_RETAIL',
                'industry' => 'ECOMMERCE',
                'name' => 'Product purchase',
                'description' => 'Buyer orders a product, seller ships, buyer confirms receipt, funds release.',
                'transaction_type' => 'GOODS',
                'default_milestones' => [
                    ['name' => 'Order confirmed', 'amount' => 100, 'description' => 'Seller accepts and ships the order.'],
                    ['name' => 'Delivery verified', 'amount' => 0, 'description' => 'Buyer confirms receipt of the product.'],
                ],
                'required_fields' => ['product_description', 'quantity', 'delivery_address'],
                'config' => ['release_condition' => 'BUYER_CONFIRMATION', 'allow_auto_release' => false],
            ],
            [
                'code' => 'TOURISM_BOOKING',
                'industry' => 'TOURISM',
                'name' => 'Tour booking agreement',
                'description' => 'Tourist books a tour, operator performs the service, tourist confirms completion.',
                'transaction_type' => 'SERVICE',
                'default_milestones' => [
                    ['name' => 'Booking confirmed', 'amount' => 100, 'description' => 'Tour operator accepts the booking.'],
                ],
                'required_fields' => ['service_description', 'travel_dates', 'traveller_count'],
                'config' => ['release_condition' => 'BUYER_CONFIRMATION', 'allow_auto_release' => false],
            ],
            [
                'code' => 'CONSTRUCTION_PROJECT',
                'industry' => 'CONSTRUCTION',
                'name' => 'Milestone-based project',
                'description' => 'Client funds a project; contractor completes milestones with evidence; approved milestones release.',
                'transaction_type' => 'PROJECT',
                'default_milestones' => [
                    ['name' => 'Mobilisation', 'amount' => 30, 'description' => 'Site preparation and mobilisation.'],
                    ['name' => 'Primary works', 'amount' => 50, 'description' => 'Core construction works.'],
                    ['name' => 'Handover', 'amount' => 20, 'description' => 'Snagging and handover.'],
                ],
                'required_fields' => ['project_scope', 'site_location', 'completion_date'],
                'config' => ['release_condition' => 'MILESTONE_COMPLETION', 'allow_auto_release' => false],
            ],
            [
                'code' => 'FREELANCE_SERVICE',
                'industry' => 'FREELANCING',
                'name' => 'Freelance engagement',
                'description' => 'Client funds escrow; freelancer submits deliverables; client approves and payment releases.',
                'transaction_type' => 'SERVICE',
                'default_milestones' => [
                    ['name' => 'First draft', 'amount' => 50, 'description' => 'Initial deliverable submission.'],
                    ['name' => 'Final delivery', 'amount' => 50, 'description' => 'Final approved deliverable.'],
                ],
                'required_fields' => ['deliverable_description', 'skills_required', 'deadline'],
                'config' => ['release_condition' => 'CLIENT_APPROVAL', 'allow_auto_release' => false],
            ],
            [
                'code' => 'LOGISTICS_SHIPMENT',
                'industry' => 'TRANSPORT',
                'name' => 'Shipment contract',
                'description' => 'Shipper pays; transporter delivers; delivery verification releases funds.',
                'transaction_type' => 'LOGISTICS',
                'default_milestones' => [
                    ['name' => 'Cargo collected', 'amount' => 50, 'description' => 'Pickup confirmed with proof.'],
                    ['name' => 'Delivered', 'amount' => 50, 'description' => 'Delivery note signed by consignee.'],
                ],
                'required_fields' => ['cargo_description', 'pickup_location', 'delivery_location', 'weight'],
                'config' => ['release_condition' => 'VERIFIED_DELIVERY', 'allow_auto_release' => false],
            ],
            [
                'code' => 'EDUCATION_TRAINING',
                'industry' => 'EDUCATION',
                'name' => 'Training programme',
                'description' => 'Learner funds a course; provider delivers sessions; completion releases payment.',
                'transaction_type' => 'SERVICE',
                'default_milestones' => [
                    ['name' => 'Course start', 'amount' => 40, 'description' => 'Onboarding and first sessions delivered.'],
                    ['name' => 'Completion', 'amount' => 60, 'description' => 'All sessions and assessments completed.'],
                ],
                'required_fields' => ['course_title', 'schedule', 'participant_count'],
                'config' => ['release_condition' => 'BUYER_CONFIRMATION', 'allow_auto_release' => true],
            ],
            [
                'code' => 'AGRI_COMMODITY',
                'industry' => 'AGRICULTURE',
                'name' => 'Commodity trade',
                'description' => 'Buyer funds; farmer delivers produce; quality verification releases funds.',
                'transaction_type' => 'GOODS',
                'default_milestones' => [
                    ['name' => 'Delivery to warehouse', 'amount' => 100, 'description' => 'Produce delivered and weighed.'],
                ],
                'required_fields' => ['commodity', 'quantity', 'quality_grade', 'delivery_warehouse'],
                'config' => ['release_condition' => 'VERIFIED_DELIVERY', 'allow_auto_release' => false],
            ],
            [
                'code' => 'EVENT_SERVICES',
                'industry' => 'EVENTS',
                'name' => 'Event services contract',
                'description' => 'Client books event services; provider performs; event completion releases payment.',
                'transaction_type' => 'SERVICE',
                'default_milestones' => [
                    ['name' => 'Booking deposit', 'amount' => 30, 'description' => 'Date reserved and planning starts.'],
                    ['name' => 'Event delivered', 'amount' => 70, 'description' => 'Services rendered on the event date.'],
                ],
                'required_fields' => ['event_type', 'event_date', 'venue', 'guest_count'],
                'config' => ['release_condition' => 'CLIENT_APPROVAL', 'allow_auto_release' => false],
            ],
            [
                'code' => 'VEHICLE_SALE',
                'industry' => 'AUTOMOTIVE',
                'name' => 'Vehicle sale',
                'description' => 'Buyer funds escrow; seller transfers vehicle with documents; inspection confirms release.',
                'transaction_type' => 'GOODS',
                'default_milestones' => [
                    ['name' => 'Vehicle inspected', 'amount' => 100, 'description' => 'Inspection and document verification complete.'],
                ],
                'required_fields' => ['vehicle_make', 'vehicle_model', 'year', 'registration_number', 'inspection_location'],
                'config' => ['release_condition' => 'BUYER_CONFIRMATION', 'allow_auto_release' => false],
            ],
            [
                'code' => 'GENERAL_AGREEMENT',
                'industry' => 'GENERAL',
                'name' => 'General business agreement',
                'description' => 'Configurable escrow for any business agreement with custom terms and conditions.',
                'transaction_type' => 'AGREEMENT',
                'default_milestones' => [
                    ['name' => 'Obligations performed', 'amount' => 100, 'description' => 'Agreed obligations delivered.'],
                ],
                'required_fields' => ['obligations', 'completion_criteria'],
                'config' => ['release_condition' => 'BUYER_CONFIRMATION', 'allow_auto_release' => false],
            ],
        ];

        foreach ($templates as $template) {
            TransactionTemplate::query()->updateOrCreate(['code' => $template['code']], $template);
        }
    }
}
