<?php
// Run with php tests/Integration/RequiredAnswers.php on an installed test instance.
if (PHP_SAPI !== 'cli') {
   exit;
}
require dirname(__DIR__, 4) . '/inc/includes.php';
Plugin::load('formcreator');

// Stop before notifications and target execution, even if a regression accepts bad input.
class SubmissionProbe extends PluginFormcreatorFormAnswer {
   public $saved = false;

   public static function getTable($classname = null) {
      return PluginFormcreatorFormAnswer::getTable();
   }

   public function post_addItem() {
      $this->saved = true;
   }
}

function insertFixture(string $class, array $fields): int {
   global $DB;
   if (!$DB->insert($class::getTable(), $fields)) {
      throw new RuntimeException("Cannot create $class");
   }
   return $DB->insertId();
}

$DB->beginTransaction();
try {
   $formId = insertFixture(PluginFormcreatorForm::class, [
      'name' => 'Required answers',
      'access_rights' => PluginFormcreatorForm::ACCESS_PRIVATE,
      'validation_required' => PluginFormcreatorForm::VALIDATION_NONE,
   ]);
   $form = ['plugin_formcreator_forms_id' => $formId];
   insertFixture(PluginFormcreatorTargetWorkflow::class, $form + ['name' => 'Workflow']);
   $sectionId = insertFixture(PluginFormcreatorSection::class, $form + [
      'name' => 'Questions',
      'show_rule' => PluginFormcreatorCondition::SHOW_RULE_ALWAYS,
   ]);
   $question = static function ($type, $required = true, $rule = PluginFormcreatorCondition::SHOW_RULE_ALWAYS) use ($sectionId) {
      return 'formcreator_field_' . insertFixture(PluginFormcreatorQuestion::class, [
         'plugin_formcreator_sections_id' => $sectionId,
         'name' => $type,
         'fieldtype' => $type,
         'values' => json_encode(['Yes', 'No']),
         'required' => (int) $required,
         'show_rule' => $rule,
      ]);
   };
   $radio = $question('radios');
   $date = $question('datetime');
   $urgency = $question('urgency');
   $text = $question('text');
   $details = $question('textarea');
   $question('radios', false);
   $question('radios', true, PluginFormcreatorCondition::SHOW_RULE_HIDDEN);
   $complete = $form + [
      $radio => 'Yes',
      $date => '2026-12-14 12:00:00',
      $urgency => '3',
      $text => '0',
      $details => '<p>Details</p>',
   ];

   $failures = [];
   foreach ([
      'complete' => [[], true],
      'image only' => [[$details => '<p><img src="example.png"></p>'], true],
      'missing radio' => [[$radio => null], false],
      'missing date' => [[$date => null], false],
      'missing urgency' => [[$urgency => null], false],
      'missing details' => [[$details => null], false],
      'empty text' => [[$text => ''], false],
      'blank text' => [[$text => " \t "], false],
      'empty editor' => [[$details => '<p>&nbsp;<br></p>'], false],
   ] as $case => [$changes, $expected]) {
      $input = array_filter($changes + $complete, static fn($value) => $value !== null);
      $answer = new SubmissionProbe();
      $accepted = $answer->add($input, [], false) !== false;
      if ($accepted !== $expected || $answer->saved !== $expected) {
         $failures[] = $case;
      }
   }
   if ($failures) {
      throw new RuntimeException('Unexpected submission result for ' . implode(', ', $failures));
   }
   echo "Required answer checks passed.\n";
} finally {
   $DB->rollBack();
}
