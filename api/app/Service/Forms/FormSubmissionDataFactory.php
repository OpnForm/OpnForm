<?php

namespace App\Service\Forms;

use App\Models\Forms\Form;
use Faker;

class FormSubmissionDataFactory
{
    private ?Faker\Generator $faker;

    /**
     * If true, then format expected by answer endpoint
     * otherwise, format of answer as we store it in the FormSubmission's data
     */
    private bool $answerFormat = true;

    public function __construct(private Form $form)
    {
        $this->faker = Faker\Factory::create();
    }

    public static function generateSubmissionData(Form $form, array $data = [])
    {
        return (new self($form))->createSubmissionData($data);
    }

    public function asFormSubmissionData()
    {
        $this->answerFormat = false;
        return $this;
    }

    public function createSubmissionData($mergeData = [])
    {
        $data = [];

        // for all non-hidden fields in form, create some fake data
        collect($this->form->properties)->each(function ($property) use (&$data) {
            $value = null;
            switch ($property['type']) {
                case 'text':
                    $value = $this->faker->name();
                    break;
                case 'email':
                    $value = $this->faker->unique()->email();
                    break;
                case 'checkbox':
                    $value = $this->faker->randomElement([true, false]);
                    break;
                case 'number':
                    $value = $this->faker->numberBetween();
                    break;
                case 'rating':
                    $value = $this->faker->numberBetween(1, max(1, (int) ($property['rating_max_value'] ?? 5)));
                    break;
                case 'scale':
                    $value = $this->generateRangeValue($property['scale_min_value'] ?? 1, $property['scale_max_value'] ?? 5, $property['scale_step_value'] ?? 1);
                    break;
                case 'slider':
                    $value = $this->generateRangeValue($property['slider_min_value'] ?? 0, $property['slider_max_value'] ?? 50, $property['slider_step_value'] ?? 5);
                    break;
                case 'url':
                    $value = $this->faker->url();
                    break;
                case 'phone_number':
                    $value = 'FR+33749119783';
                    break;
                case 'date':
                    $value = $this->faker->date();
                    break;
                case 'select':
                    $value = $this->generateSelectValue($property);
                    break;
                case 'multi_select':
                    $value = $this->generateMultiSelectValues($property);
                    break;
                case 'files':
                    $value = null; // TODO: Will do this in future
                    break;
            }
            $data[$property['id']] = $value;
        });

        if (!$this->answerFormat) {
            $data = $this->formatAsSubmissionData($data);
        }

        return array_merge($data, $mergeData);
    }

    private function formatAsSubmissionData($data)
    {
        return $data;
    }

    /**
     * A value the scale or slider input could produce: min, min + step, ... up to max
     */
    private function generateRangeValue($min, $max, $step)
    {
        $min = (float) $min;
        $step = (float) $step;
        $stepCount = $step > 0 ? (int) floor(((float) $max - $min) / $step) : 0;

        $value = $min + $this->faker->numberBetween(0, max(0, $stepCount)) * $step;

        return floor($value) == $value ? (int) $value : $value;
    }

    private function generateSelectValue($property)
    {
        if (empty($property['options'])) {
            return null;
        }

        $option = $this->faker->randomElement($property['options']);
        // Support both [{id: ...}] and ["id1", "id2"] option formats
        if (is_array($option) && array_key_exists('id', $option)) {
            return $option['id'];
        }

        return $option;
    }

    private function generateMultiSelectValues($property)
    {
        if (empty($property['options'])) {
            return [];
        }

        // Normalize options to a flat list of IDs/values
        $normalizedValues = array_values(array_filter(array_map(function ($option) {
            if (is_array($option) && array_key_exists('id', $option)) {
                return $option['id'];
            }
            return is_scalar($option) ? $option : null;
        }, $property['options']), function ($value) {
            return $value !== null && $value !== '';
        }));

        if (count($normalizedValues) === 0) {
            // Nothing valid to choose from
            return [];
        }

        $numOptions = count($normalizedValues);
        $numToSelect = $this->faker->numberBetween(1, min(3, $numOptions));

        return $this->faker->randomElements($normalizedValues, $numToSelect);
    }
}
