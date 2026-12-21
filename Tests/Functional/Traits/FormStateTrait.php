<?php

declare(strict_types=1);

/*
 * This file is part of the package jweiland/events2.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace JWeiland\Events2\Tests\Functional\Traits;

use TYPO3\CMS\Core\Crypto\HashAlgo;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Form\Domain\Runtime\FormState;
use TYPO3\CMS\Form\Security\HashScope;

/**
 * Signs a form state of EXT:form like the FormViewHelper does it for the hidden field "__state",
 * to submit a page of a form in a functional test.
 */
trait FormStateTrait
{
    protected function signFormState(FormState $formState): string
    {
        return GeneralUtility::makeInstance(HashService::class)->appendHmac(
            base64_encode(serialize($formState)),
            HashScope::FormState->prefix(),
            HashAlgo::SHA3_256,
        );
    }
}
