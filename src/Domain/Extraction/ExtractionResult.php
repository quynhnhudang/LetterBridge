<?php

declare(strict_types=1);

namespace Letterbridge\Domain\Extraction;

/**
 * Everything the extractor proposed for one letter: at most one value per
 * field. A field it found nothing for is simply missing.
 */
final readonly class ExtractionResult
{
    /** @var array<string, ProposedField> */
    private array $fields;

    /**
     * @param  list<ProposedField>  $fields
     */
    public function __construct(array $fields)
    {
        $byName = [];

        foreach ($fields as $field) {
            if (isset($byName[$field->field->value])) {
                throw InvalidValue::duplicateField();
            }

            $byName[$field->field->value] = $field;
        }

        $this->fields = $byName;
    }

    public function get(FieldName $name): ?ProposedField
    {
        return $this->fields[$name->value] ?? null;
    }

    /**
     * @return list<ProposedField> in the order of FieldName's cases
     */
    public function fields(): array
    {
        return array_values(array_filter(array_map(
            fn (FieldName $name): ?ProposedField => $this->get($name),
            FieldName::cases(),
        )));
    }
}
