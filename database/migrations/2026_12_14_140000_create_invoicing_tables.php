<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Each table is guarded on its own: MariaDB has no DDL transactions, so a
     * partially failed run can be resumed with a second `migrate`.
     */
    public function up(): void
    {
        if (! Schema::hasTable('membership_fee_types')) {
            Schema::create('membership_fee_types', function (Blueprint $table) {
                $table->id();
                $table->string('name')->unique();
                $table->string('member_status')->nullable()->unique();
                $table->text('description')->nullable();
                $table->bigInteger('amount_cents');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('membership_fee_campaigns')) {
            Schema::create('membership_fee_campaigns', function (Blueprint $table) {
                $table->id();
                $table->unsignedSmallInteger('year')->unique();
                $table->string('name');
                $table->date('issue_date');
                $table->date('due_date');
                $table->string('status');
                $table->timestamp('issuing_started_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'mfc_created_by_fk')->nullOnDelete();
                $table->timestamps();

                $table->index('status');
            });
        }

        if (! Schema::hasTable('billing_customers')) {
            Schema::create('billing_customers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('member_id')->nullable()->unique()->constrained()->nullOnDelete();
                $table->string('type');
                $table->string('first_name')->nullable();
                $table->string('last_name')->nullable();
                $table->string('organization_name')->nullable();
                $table->string('address');
                $table->string('postal_code', 20);
                $table->string('city');
                $table->char('country', 2)->default('CH');
                $table->string('email')->nullable();
                $table->string('phone')->nullable();
                $table->string('preferred_invoice_delivery')->default('postal');
                $table->timestamps();
                $table->boolean('sync_with_member')->default(true);
                $table->timestamp('last_synced_at')->nullable();

                $table->index(['last_name', 'first_name']);
                $table->index('organization_name');
            });
        }

        if (! Schema::hasTable('invoices')) {
            Schema::create('invoices', function (Blueprint $table) {
                $table->id();
                $table->foreignId('billing_customer_id')->constrained()->restrictOnDelete();
                $table->foreignId('membership_fee_campaign_id')
                    ->nullable()
                    ->constrained('membership_fee_campaigns', 'id', 'invoices_campaign_fk')
                    ->nullOnDelete();
                $table->string('type');
                $table->string('status');
                $table->string('invoice_number', 16)->nullable()->unique();
                $table->string('recipient_name');
                $table->string('recipient_address');
                $table->string('recipient_postal_code', 20);
                $table->string('recipient_city');
                $table->char('recipient_country', 2);
                $table->string('recipient_email')->nullable();
                $table->string('delivery_method');
                $table->date('issue_date')->nullable();
                $table->date('due_date')->nullable();
                $table->char('currency', 3)->default('CHF');
                $table->bigInteger('subtotal_cents');
                $table->bigInteger('total_cents');
                $table->timestamp('issued_at')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->foreignId('cancelled_by')->nullable()->constrained('users', 'id', 'invoices_cancelled_by_fk')->nullOnDelete();
                $table->text('cancellation_reason')->nullable();
                $table->string('payment_reference', 32)->nullable();
                $table->string('creditor_name')->nullable();
                $table->string('creditor_address')->nullable();
                $table->string('creditor_postal_code', 20)->nullable();
                $table->string('creditor_city')->nullable();
                $table->char('creditor_country', 2)->nullable();
                $table->string('creditor_iban', 34)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'invoices_created_by_fk')->nullOnDelete();
                $table->timestamps();

                $table->index('status');
                $table->index('type');
                $table->index('issue_date');
                $table->index('due_date');
            });
        }

        if (! Schema::hasTable('invoice_items')) {
            Schema::create('invoice_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
                $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
                $table->string('type');
                $table->text('description');
                $table->decimal('quantity', 10, 3)->default(1);
                $table->bigInteger('unit_price_cents');
                $table->bigInteger('total_cents');
                $table->unsignedInteger('position')->default(0);
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index(['invoice_id', 'position']);
            });
        }

        if (! Schema::hasTable('invoice_sequences')) {
            Schema::create('invoice_sequences', function (Blueprint $table) {
                $table->id();
                $table->unsignedSmallInteger('year')->unique();
                $table->unsignedInteger('last_number')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('payments')) {
            Schema::create('payments', function (Blueprint $table) {
                $table->id();
                $table->bigInteger('amount_cents');
                $table->char('currency', 3)->default('CHF');
                $table->string('method');
                $table->date('payment_date');
                $table->string('reference')->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'payments_created_by_fk')->nullOnDelete();
                $table->timestamps();
                $table->uuid('idempotency_key')->nullable()->unique();
                $table->timestamp('voided_at')->nullable();
                $table->foreignId('voided_by')->nullable();
                $table->text('void_reason')->nullable();

                $table->index('payment_date');
                $table->foreign('voided_by', 'payments_voided_by_fk')->references('id')->on('users')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('invoice_payments')) {
            Schema::create('invoice_payments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
                $table->foreignId('payment_id')->constrained()->restrictOnDelete();
                $table->bigInteger('amount_cents');
                $table->timestamps();
                $table->uuid('idempotency_key')->nullable()->unique();
                $table->timestamp('reversed_at')->nullable();
                $table->foreignId('reversed_by')->nullable();
                $table->text('reversal_reason')->nullable();

                $table->index('payment_id');
                $table->index(['invoice_id', 'payment_id']);
                $table->foreign('reversed_by', 'invoice_payments_reversed_by_fk')->references('id')->on('users')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('membership_fee_campaign_members')) {
            Schema::create('membership_fee_campaign_members', function (Blueprint $table) {
                $table->id();
                $table->foreignId('membership_fee_campaign_id')
                    ->constrained('membership_fee_campaigns', 'id', 'mfc_members_campaign_fk')
                    ->cascadeOnDelete();
                $table->foreignId('member_id')->constrained()->restrictOnDelete();
                $table->foreignId('billing_customer_id')->constrained()->restrictOnDelete();
                $table->foreignId('membership_fee_type_id')->nullable();
                $table->string('fee_type_name')->nullable();
                $table->bigInteger('base_amount_cents');
                $table->bigInteger('discount_amount_cents')->default(0);
                $table->text('discount_reason')->nullable();
                $table->bigInteger('final_amount_cents');
                $table->string('status');
                $table->string('delivery_method');
                $table->foreignId('validated_by')->nullable()->constrained('users', 'id', 'mfc_members_validated_by_fk')->nullOnDelete();
                $table->timestamp('validated_at')->nullable();
                $table->foreignId('invoice_id')->nullable()->constrained('invoices', 'id', 'mfc_members_invoice_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique(['membership_fee_campaign_id', 'member_id'], 'mfc_members_campaign_member_unique');
                $table->index('member_id');
                $table->index('billing_customer_id');
                $table->index('invoice_id');
                $table->foreign('membership_fee_type_id', 'mfc_members_fee_type_fk')->references('id')->on('membership_fee_types')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('invoice_deliveries')) {
            Schema::create('invoice_deliveries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
                $table->string('channel');
                $table->string('recipient');
                $table->string('status');
                $table->timestamp('processed_at')->nullable();
                $table->foreignId('processed_by')->nullable()->constrained('users', 'id', 'invoice_deliveries_processed_by_fk')->nullOnDelete();
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->uuid('batch_id')->nullable();
                $table->text('error')->nullable();

                $table->index(['invoice_id', 'status']);
                $table->index(['channel', 'status']);
                $table->index('batch_id');
            });
        }

        if (! Schema::hasTable('invoice_reminders')) {
            Schema::create('invoice_reminders', function (Blueprint $table) {
                $table->id();
                $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
                $table->string('channel');
                $table->string('recipient');
                $table->bigInteger('outstanding_amount_cents');
                $table->string('status');
                $table->timestamp('processed_at')->nullable();
                $table->foreignId('processed_by')->nullable()->constrained('users', 'id', 'invoice_reminders_processed_by_fk')->nullOnDelete();
                $table->timestamps();
                $table->text('error')->nullable();

                $table->index(['invoice_id', 'status']);
            });
        }

        if (! Schema::hasTable('invoice_activity_logs')) {
            Schema::create('invoice_activity_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users', 'id', 'invoice_activity_logs_user_fk')->nullOnDelete();
                $table->string('action');
                $table->text('description')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['invoice_id', 'created_at']);
                $table->index('action');
            });
        }

        if (! Schema::hasTable('credit_note_sequences')) {
            Schema::create('credit_note_sequences', function (Blueprint $table) {
                $table->id();
                $table->unsignedSmallInteger('year')->unique();
                $table->unsignedInteger('last_number')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('credit_notes')) {
            Schema::create('credit_notes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
                $table->foreignId('billing_customer_id')->constrained()->restrictOnDelete();
                $table->string('credit_note_number', 20)->nullable()->unique();
                $table->string('status');
                $table->text('reason');
                $table->date('issue_date')->nullable();
                $table->char('currency', 3)->default('CHF');
                $table->bigInteger('subtotal_cents');
                $table->bigInteger('total_cents');
                $table->string('recipient_name');
                $table->string('recipient_address');
                $table->string('recipient_postal_code', 20);
                $table->string('recipient_city');
                $table->char('recipient_country', 2);
                $table->string('recipient_email')->nullable();
                $table->string('creditor_name')->nullable();
                $table->string('creditor_address')->nullable();
                $table->string('creditor_postal_code', 20)->nullable();
                $table->string('creditor_city')->nullable();
                $table->char('creditor_country', 2)->nullable();
                $table->string('creditor_iban', 34)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'credit_notes_created_by_fk')->nullOnDelete();
                $table->timestamp('issued_at')->nullable();
                $table->timestamps();

                $table->index(['invoice_id', 'status']);
                $table->index('billing_customer_id');
            });
        }

        if (! Schema::hasTable('credit_note_items')) {
            Schema::create('credit_note_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('credit_note_id')->constrained()->cascadeOnDelete();
                $table->foreignId('invoice_item_id')->nullable()->constrained('invoice_items', 'id', 'cni_invoice_item_fk')->restrictOnDelete();
                $table->text('description');
                $table->decimal('quantity', 10, 3)->default(1);
                $table->bigInteger('unit_price_cents');
                $table->bigInteger('total_cents');
                $table->unsignedInteger('position')->default(0);
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index(['credit_note_id', 'position']);
            });
        }

        if (! Schema::hasTable('credit_note_applications')) {
            Schema::create('credit_note_applications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('credit_note_id')->constrained()->restrictOnDelete();
                $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
                $table->bigInteger('amount_cents');
                $table->timestamp('applied_at');
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'credit_applications_created_by_fk')->nullOnDelete();
                $table->timestamps();

                $table->index(['credit_note_id', 'invoice_id']);
            });
        }

        if (! Schema::hasTable('customer_account_entries')) {
            Schema::create('customer_account_entries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('billing_customer_id')->constrained()->restrictOnDelete();
                $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('credit_note_id')
                    ->nullable()
                    ->constrained('credit_notes', 'id', 'customer_entries_credit_note_fk')
                    ->nullOnDelete();
                $table->string('type');
                $table->bigInteger('debit_cents')->default(0);
                $table->bigInteger('credit_cents')->default(0);
                $table->timestamp('occurred_at');
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'customer_entries_created_by_fk')->nullOnDelete();
                $table->json('metadata')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['billing_customer_id', 'occurred_at']);
                $table->index(['invoice_id', 'type']);
                $table->index(['credit_note_id', 'type']);
            });
        }

        if (! Schema::hasTable('credit_note_application_reversals')) {
            Schema::create('credit_note_application_reversals', function (Blueprint $table) {
                $table->id();
                $table->foreignId('credit_note_application_id')
                    ->constrained('credit_note_applications', 'id', 'cnar_application_fk')
                    ->restrictOnDelete();
                $table->bigInteger('amount_cents');
                $table->text('reason');
                $table->timestamp('reversed_at');
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cna_reversals_created_by_fk')->nullOnDelete();
                $table->timestamp('created_at')->useCurrent();

                $table->index('credit_note_application_id', 'cnar_application_index');
            });
        }

        if (! Schema::hasTable('credit_note_refunds')) {
            Schema::create('credit_note_refunds', function (Blueprint $table) {
                $table->id();
                $table->foreignId('credit_note_id')->constrained()->restrictOnDelete();
                $table->bigInteger('amount_cents');
                $table->date('refund_date');
                $table->string('payment_method');
                $table->string('reference')->nullable();
                $table->text('notes')->nullable();
                $table->uuid('idempotency_key')->nullable()->unique();
                $table->timestamp('reversed_at')->nullable();
                $table->foreignId('reversed_by')->nullable()->constrained('users', 'id', 'credit_note_refunds_reversed_by_fk')->nullOnDelete();
                $table->text('reversal_reason')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'credit_note_refunds_created_by_fk')->nullOnDelete();
                $table->timestamps();

                $table->index(['credit_note_id', 'refund_date']);
            });
        }

        if (! Schema::hasTable('credit_note_reversal_sequences')) {
            Schema::create('credit_note_reversal_sequences', function (Blueprint $table) {
                $table->id();
                $table->unsignedSmallInteger('year')->unique();
                $table->unsignedInteger('last_number')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('credit_note_reversals')) {
            Schema::create('credit_note_reversals', function (Blueprint $table) {
                $table->id();
                $table->foreignId('credit_note_id')->constrained()->restrictOnDelete();
                $table->string('credit_note_reversal_number', 20)->nullable()->unique();
                $table->string('status');
                $table->text('reason');
                $table->date('issue_date')->nullable();
                $table->char('currency', 3)->default('CHF');
                $table->bigInteger('total_cents');
                $table->string('recipient_name');
                $table->string('recipient_address');
                $table->string('recipient_postal_code', 20);
                $table->string('recipient_city');
                $table->char('recipient_country', 2);
                $table->string('recipient_email')->nullable();
                $table->string('creditor_name')->nullable();
                $table->string('creditor_address')->nullable();
                $table->string('creditor_postal_code', 20)->nullable();
                $table->string('creditor_city')->nullable();
                $table->char('creditor_country', 2)->nullable();
                $table->string('creditor_iban', 34)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'credit_note_reversals_created_by_fk')->nullOnDelete();
                $table->timestamp('issued_at')->nullable();
                $table->timestamps();

                $table->index(['credit_note_id', 'status']);
            });
        }

        if (! Schema::hasTable('credit_note_reversal_items')) {
            Schema::create('credit_note_reversal_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('credit_note_reversal_id')->constrained()->cascadeOnDelete();
                $table->foreignId('credit_note_item_id')->nullable()->constrained('credit_note_items', 'id', 'cnr_items_credit_note_item_fk')->restrictOnDelete();
                $table->text('description');
                $table->bigInteger('amount_cents');
                $table->unsignedInteger('position')->default(0);
                $table->timestamps();

                $table->index(['credit_note_reversal_id', 'position'], 'cnr_items_reversal_position_index');
            });
        }

        if (! Schema::hasTable('invoicing_settings')) {
            Schema::create('invoicing_settings', function (Blueprint $table) {
                $table->id();
                $table->string('creditor_name');
                $table->string('creditor_address');
                $table->string('creditor_postal_code', 20);
                $table->string('creditor_city');
                $table->char('creditor_country', 2)->default('CH');
                $table->string('creditor_iban', 34);
                $table->foreignId('updated_by')->nullable()->constrained('users', 'id', 'invoicing_settings_updated_by_fk')->nullOnDelete();
                $table->timestamps();
                $table->string('envelope_window', 10)->default('left');
                $table->string('reply_to_email')->nullable();
            });
        }

        if (! Schema::hasTable('financial_documents')) {
            Schema::create('financial_documents', function (Blueprint $table) {
                $table->id();
                $table->morphs('documentable');
                $table->string('status');
                $table->string('disk')->default('local');
                $table->string('path');
                $table->char('sha256', 64);
                $table->text('error')->nullable();
                $table->timestamp('generated_at');
                $table->timestamp('archived_at')->nullable();
                $table->timestamps();

                $table->unique(['documentable_type', 'documentable_id']);
            });
        }

        if (! Schema::hasTable('membership_fee_campaign_activity_logs')) {
            Schema::create('membership_fee_campaign_activity_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('membership_fee_campaign_id')
                    ->constrained('membership_fee_campaigns', 'id', 'mfc_activity_campaign_fk')
                    ->cascadeOnDelete();
                $table->foreignId('membership_fee_campaign_member_id')
                    ->nullable()
                    ->constrained('membership_fee_campaign_members', 'id', 'mfc_activity_member_fk')
                    ->nullOnDelete();
                $table->foreignId('user_id')
                    ->nullable()
                    ->constrained('users', 'id', 'mfc_activity_user_fk')
                    ->nullOnDelete();
                $table->string('action');
                $table->text('description')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['membership_fee_campaign_id', 'created_at'], 'mfc_activity_campaign_created_index');
                $table->index(['membership_fee_campaign_member_id', 'created_at'], 'mfc_activity_member_created_index');
                $table->index('action', 'mfc_activity_action_index');
            });
        }

        if (! Schema::hasTable('invoicing_audit_logs')) {
            Schema::create('invoicing_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->morphs('auditable');
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('action');
                $table->json('changes')->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('invoicing_audit_logs');
        Schema::dropIfExists('membership_fee_campaign_activity_logs');
        Schema::dropIfExists('financial_documents');
        Schema::dropIfExists('invoicing_settings');
        Schema::dropIfExists('credit_note_reversal_items');
        Schema::dropIfExists('credit_note_reversals');
        Schema::dropIfExists('credit_note_reversal_sequences');
        Schema::dropIfExists('credit_note_refunds');
        Schema::dropIfExists('credit_note_application_reversals');
        Schema::dropIfExists('customer_account_entries');
        Schema::dropIfExists('credit_note_applications');
        Schema::dropIfExists('credit_note_items');
        Schema::dropIfExists('credit_notes');
        Schema::dropIfExists('credit_note_sequences');
        Schema::dropIfExists('invoice_activity_logs');
        Schema::dropIfExists('invoice_reminders');
        Schema::dropIfExists('invoice_deliveries');
        Schema::dropIfExists('membership_fee_campaign_members');
        Schema::dropIfExists('invoice_payments');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoice_sequences');
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('billing_customers');
        Schema::dropIfExists('membership_fee_campaigns');
        Schema::dropIfExists('membership_fee_types');
    }
};
