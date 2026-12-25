<?php

use Rishadblack\WireTomselect\Tests\BrowserTestCase;
use Rishadblack\WireTomselect\Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature');
pest()->extend(BrowserTestCase::class)->in('Browser');
