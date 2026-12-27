<?php

declare(strict_types=1);

namespace MarkupCarve\Tempest\Validation;

use Attribute;
use InvalidArgumentException;
use MarkupCarve\Carve\Carve;
use MarkupCarve\Carve\CarveException;
use MarkupCarve\Carve\Diagnostics\Channel;
use MarkupCarve\Carve\Option\RenderProfile;
use MarkupCarve\Carve\Option\Rules;
use MarkupCarve\Carve\Options;
use MarkupCarve\Tempest\CarveProfile;
use Tempest\Validation\HasErrorMessage;
use Tempest\Validation\Rule;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final class ValidCarve implements Rule, HasErrorMessage
{
    private string $error = '';

    /**
     * @param \MarkupCarve\Tempest\CarveProfile|null $profile
     * @param bool $strict
     * @param bool $lint
     * @param int|null $maxLength
     * @param string|null $message
     * @param \MarkupCarve\Carve\Option\Rules|array<string, \MarkupCarve\Carve\Option\RuleState> $lintRules
     *
     * @throws \InvalidArgumentException
     */
    public function __construct(
        private readonly ?CarveProfile $profile = null,
        private readonly bool $strict = false,
        private readonly bool $lint = false,
        private readonly ?int $maxLength = null,
        private readonly ?string $message = null,
        private readonly Rules|array $lintRules = [],
    ) {
        if ($maxLength !== null && $maxLength < 0) {
            throw new InvalidArgumentException('Carve maximum length must not be negative.');
        }
    }

    public function isValid(mixed $value): bool
    {
        if ($value === null || $value === '') {
            return true;
        }
        if (!is_string($value)) {
            return $this->fail('value must be a string');
        }
        if ($this->maxLength !== null && mb_strlen($value) > $this->maxLength) {
            return $this->fail(sprintf('must not exceed %d characters', $this->maxLength));
        }

        try {
            $result = Carve::renderWithDiagnostics($value, new Options(
                profile: RenderProfile::from($this->profile === null ? 'full' : $this->profile->value),
                // The default limit can hold back the profile entry behind unrelated losses.
                maxLosses: PHP_INT_MAX,
            ));
        } catch (CarveException $exception) {
            return $this->fail($exception->getMessage());
        }
        foreach ($result->diagnostics as $diagnostic) {
            if (str_starts_with($diagnostic->code->value, 'profile-')) {
                return $this->fail(sprintf('markup is not allowed by the %s profile', $this->profile === null ? 'configured' : $this->profile->value));
            }
            if ($this->strict && $diagnostic->channel === Channel::Parse) {
                return $this->fail($diagnostic->message);
            }
        }
        if ($this->lint) {
            $findings = Carve::lint($value, new Options(rules: $this->lintRules));
            if ($findings !== []) {
                return $this->fail($findings[0]->message);
            }
        }

        return true;
    }

    public function getErrorMessage(): string
    {
        return str_replace('{error}', $this->error, $this->message ?? 'The value is not valid Carve markup: {error}');
    }

    private function fail(string $error): false
    {
        $this->error = $error;

        return false;
    }
}
