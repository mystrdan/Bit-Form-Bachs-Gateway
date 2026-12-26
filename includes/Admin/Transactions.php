<?php

namespace BFBG\Admin;

use BFBG\Payments\TransactionRepository;

if (!defined('ABSPATH')) {
    exit;
}

final class Transactions
{
    private $repository;

    public function __construct(TransactionRepository $repository)
    {
        $this->repository = $repository;
    }

    public function register(): void
    {
        add_action('admin_menu', array($this, 'add_menu'));
    }

    public function add_menu(): void
    {
        add_submenu_page(
            'options-general.php',
            __('Bachs Transactions', 'bit-form-bachs-gateway'),
            __('Bachs Transactions', 'bit-form-bachs-gateway'),
            'manage_options',
            'bfbg-transactions',
            array($this, 'render')
        );
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $transactions = $this->repository->get_recent(50);
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__('Bachs Transactions', 'bit-form-bachs-gateway'); ?></h1>
            <p><?php echo esc_html__('Latest 50 local transaction records. Payment status is updated only by verified server-side webhooks.', 'bit-form-bachs-gateway'); ?></p>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th><?php echo esc_html__('Created (UTC)', 'bit-form-bachs-gateway'); ?></th>
                        <th><?php echo esc_html__('Reference', 'bit-form-bachs-gateway'); ?></th>
                        <th><?php echo esc_html__('Amount', 'bit-form-bachs-gateway'); ?></th>
                        <th><?php echo esc_html__('Integration', 'bit-form-bachs-gateway'); ?></th>
                        <th><?php echo esc_html__('Status', 'bit-form-bachs-gateway'); ?></th>
                        <th><?php echo esc_html__('Bachs checkout', 'bit-form-bachs-gateway'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$transactions) : ?>
                        <tr><td colspan="6"><?php echo esc_html__('No transactions have been created yet.', 'bit-form-bachs-gateway'); ?></td></tr>
                    <?php else : ?>
                        <?php foreach ($transactions as $transaction) : ?>
                            <tr>
                                <td><?php echo esc_html($transaction['created_at']); ?></td>
                                <td><code><?php echo esc_html($transaction['reference']); ?></code></td>
                                <td><?php echo esc_html($transaction['currency'] . ' ' . $transaction['expected_amount']); ?></td>
                                <td><?php echo esc_html($transaction['integration']); ?></td>
                                <td><strong><?php echo esc_html($transaction['status']); ?></strong></td>
                                <td><code><?php echo esc_html($transaction['checkout_id']); ?></code></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
}
