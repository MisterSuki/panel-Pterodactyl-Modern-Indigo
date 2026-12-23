<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The tables of the shop. They keep the names they had on 1.x, so a panel moved from 1.x to 2.0 keeps its offers, its
 * orders and the credit of its people: a table that is already there is left as it is, only what is missing is added.
 * Every amount is a whole number of cents.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('shop_categories')) {
            Schema::create('shop_categories', function (Blueprint $table): void {
                $table->increments('id');
                $table->string('name', 60);
                $table->unsignedSmallInteger('position')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('shop_offers')) {
            Schema::create('shop_offers', function (Blueprint $table): void {
                $table->increments('id');
                $table->string('name', 80);
                $table->text('description')->nullable();
                $table->unsignedInteger('price_cents');
                $table->unsignedSmallInteger('duration_days')->default(30);
                $table->unsignedInteger('egg_id');
                $table->unsignedInteger('location_id');
                $table->unsignedInteger('memory');
                $table->unsignedInteger('disk');
                $table->unsignedInteger('cpu')->default(0);
                $table->unsignedSmallInteger('database_limit')->default(0);
                $table->unsignedSmallInteger('allocation_limit')->default(0);
                $table->unsignedSmallInteger('backup_limit')->default(0);
                $table->text('environment')->nullable();
                $table->unsignedInteger('stock')->nullable();
                $table->boolean('enabled')->default(true);
                $table->boolean('featured')->default(false);
                $table->unsignedSmallInteger('position')->default(0);
                $table->unsignedInteger('category_id')->nullable()->index();
                $table->timestamps();
            });
        } else {
            if (! Schema::hasColumn('shop_offers', 'category_id')) {
                Schema::table('shop_offers', fn (Blueprint $table) => $table->unsignedInteger('category_id')->nullable()->index());
            }
            if (! Schema::hasColumn('shop_offers', 'featured')) {
                Schema::table('shop_offers', fn (Blueprint $table) => $table->boolean('featured')->default(false));
            }
        }

        if (! Schema::hasTable('shop_wallets')) {
            Schema::create('shop_wallets', function (Blueprint $table): void {
                $table->unsignedInteger('user_id')->primary();
                $table->bigInteger('balance_cents')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('shop_orders')) {
            Schema::create('shop_orders', function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('user_id')->index();
                $table->unsignedInteger('offer_id')->nullable()->index();
                $table->string('offer_name', 80);
                $table->unsignedInteger('server_id')->nullable()->index();
                $table->string('status', 16)->default('provisioning')->index();
                $table->unsignedInteger('price_cents');
                $table->unsignedSmallInteger('duration_days');
                $table->text('base_resources')->nullable();
                $table->unsignedInteger('resource_cents')->default(0);
                $table->unsignedSmallInteger('renewals')->default(0);
                $table->timestamp('expires_at')->nullable()->index();
                $table->timestamps();
            });
        } else {
            if (! Schema::hasColumn('shop_orders', 'base_resources')) {
                Schema::table('shop_orders', fn (Blueprint $table) => $table->text('base_resources')->nullable());
            }
            if (! Schema::hasColumn('shop_orders', 'resource_cents')) {
                Schema::table('shop_orders', fn (Blueprint $table) => $table->unsignedInteger('resource_cents')->default(0));
            }
        }

        if (! Schema::hasTable('shop_payments')) {
            Schema::create('shop_payments', function (Blueprint $table): void {
                $table->increments('id');
                $table->string('token', 40)->unique();
                $table->unsignedInteger('user_id')->index();
                $table->string('provider', 16);
                $table->string('provider_ref', 120)->nullable();
                $table->unsignedInteger('amount_cents');
                $table->char('currency', 3);
                $table->string('status', 12)->default('pending')->index();
                $table->unsignedInteger('buy_offer_id')->nullable();
                $table->unsignedInteger('renew_order_id')->nullable();
                $table->text('checkout_url')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->timestamps();
                $table->unique(['provider', 'provider_ref']);
            });
        }

        if (! Schema::hasTable('shop_transactions')) {
            Schema::create('shop_transactions', function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('user_id')->index();
                $table->string('type', 16);
                $table->bigInteger('amount_cents');
                $table->bigInteger('balance_after_cents');
                $table->string('note', 160)->nullable();
                $table->unsignedInteger('payment_id')->nullable();
                $table->unsignedInteger('order_id')->nullable();
                $table->unsignedInteger('staff_id')->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }

        if (! Schema::hasTable('shop_resource_changes')) {
            Schema::create('shop_resource_changes', function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('user_id')->index();
                $table->unsignedInteger('order_id')->index();
                $table->string('description');
                $table->integer('amount_cents');
                $table->unsignedInteger('invoice_id')->nullable()->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('shop_invoices')) {
            Schema::create('shop_invoices', function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('user_id')->index();
                $table->string('period', 7);
                $table->string('status', 20)->default('open');
                $table->unsignedInteger('total_cents')->default(0);
                $table->timestamp('due_at')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->timestamps();
                $table->unique(['user_id', 'period']);
            });
        }

        if (! Schema::hasTable('shop_invoice_lines')) {
            Schema::create('shop_invoice_lines', function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('invoice_id')->index();
                $table->unsignedInteger('order_id')->nullable();
                $table->string('label');
                $table->integer('amount_cents');
                $table->timestamps();
            });
        }

        // Why the shop suspended a server, so it only ever gives back the servers it suspended itself. On 1.x the panel
        // kept this in server_suspensions; the reasons the shop wrote there are carried over.
        if (! Schema::hasTable('shop_suspensions')) {
            Schema::create('shop_suspensions', function (Blueprint $table): void {
                $table->unsignedInteger('server_id')->primary();
                $table->string('reason', 16);
                $table->timestamps();
            });

            if (Schema::hasTable('server_suspensions') && Schema::hasColumn('server_suspensions', 'reason')) {
                $reasons = [
                    'Shop: the time paid for has ended.' => 'expired',
                    'Shop: the order was cancelled.' => 'cancelled',
                    'Shop: an invoice has not been paid.' => 'unpaid',
                ];
                foreach (DB::table('server_suspensions')->whereIn('reason', array_keys($reasons))->get(['server_id', 'reason']) as $row) {
                    DB::table('shop_suspensions')->insertOrIgnore([
                        'server_id' => $row->server_id,
                        'reason' => $reasons[$row->reason],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    /**
     * The data of the shop is money people paid: removing the extension never deletes it.
     */
    public function down(): void
    {
        Schema::dropIfExists('shop_suspensions');
    }
};
