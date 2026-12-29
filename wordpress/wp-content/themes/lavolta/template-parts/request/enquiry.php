<?php
/**
 * The form again, after an error, for a message without dates.
 *
 * @var array<string, mixed> $form
 */

use function LaVolta\Wp\Front\part;

defined('ABSPATH') || exit;

part('_enquiry_form', ['form' => $form]);
