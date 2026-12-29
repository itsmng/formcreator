<?php

/**
 * ---------------------------------------------------------------------
 * Formcreator is a plugin which allows creation of custom forms of
 * easy access.
 * ---------------------------------------------------------------------
 * LICENSE
 *
 * This file is part of Formcreator.
 *
 * Formcreator is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * Formcreator is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Formcreator. If not, see <http://www.gnu.org/licenses/>.
 * ---------------------------------------------------------------------
 * @copyright Copyright © 2011 - 2020 Teclib'
 * @license   http://www.gnu.org/licenses/gpl.txt GPLv3+
 * @link      https://github.com/pluginsGLPI/formcreator/
 * @link      https://pluginsglpi.github.io/formcreator/
 * @link      http://plugins.glpi-project.org/#/plugin/formcreator
 * ---------------------------------------------------------------------
 */

use GlpiPlugin\Formcreator\Exception\ImportFailureException;
use GlpiPlugin\Formcreator\Exception\ExportFailureException;

class PluginFormcreatorForm_Language extends CommonDBChild
implements PluginFormcreatorExportableInterface
{
   static public $itemtype = PluginFormcreatorForm::class;
   static public $items_id = 'plugin_formcreator_forms_id';

   static $rightname = 'entity';

   /**
    * Returns the type name with consideration of plural
    *
    * @param number $nb Number of item(s)
    * @return string Itemtype name
    */
   public static function getTypeName($nb = 0) {
      return _n('Form language', 'Form languages', $nb, 'formcreator');
   }

   public function defineTabs($options = []) {
      $tabs = [];
      $this->addDefaultFormTab($tabs);
      $this->addStandardTab(__CLASS__, $tabs, $options);
      return $tabs;
   }

   public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0) {
      switch ($item->getType()) {
         case PluginFormcreatorForm::class:
            return self::getTypeName(Session::getPluralNumber());
            break;
         case __CLASS__:
            $nb = 0;
            return self::createTabEntry(
               _n('Translation', 'Translations', $nb, 'formcreator'),
               $nb
            );
            break;
      }
      return '';
   }

   /**
    *
    * @param  CommonGLPI $item         Instance of a CommonGLPI Item (The Form Item)
    * @param  integer    $tabnum       Number of the current tab
    * @param  integer    $withtemplate
    *
    * @see CommonDBTM::displayTabContentForItem
    *
    * @return null                     Nothing, just display the list
    */
   public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0) {
      switch (get_class($item)) {
         case PluginFormcreatorForm::class:
            self::showForForm($item, $withtemplate);
            break;
         case __CLASS__:
            /** @var self $item */
            switch ($tabnum) {
               case 0:
                  break;
               case 1:
                  $item->showTranslations();
                  break;
            }
      }
   }

   public function prepareInputForAdd($input) {
      $formFk = PluginFormcreatorForm::getForeignKeyField();
      if (!isset($input['name'])) {
         Session::addMessageAfterRedirect(
            __('The name cannot be empty!', 'formcreator'),
            false,
            ERROR
         );
         return [];
      }
      if (!isset($input[$formFk])) {
         Session::addMessageAfterRedirect(
            __('The language must be associated to a form!', 'formcreator'),
            false,
            ERROR
         );
         return [];
      }

      // generate a unique id
      if (!isset($input['uuid'])
            || empty($input['uuid'])) {
         $input['uuid'] = plugin_formcreator_getUuid();
      }

      return $input;
   }

   public function prepareInputForUpdate($input) {
      $formFk = PluginFormcreatorForm::getForeignKeyField();
      unset($input[$formFk]);
      unset($input['name']);

      // generate a uniq id
      if (!isset($input['uuid'])
            || empty($input['uuid'])) {
         $input['uuid'] = plugin_formcreator_getUuid();
      }

      return $input;
   }

   public function post_updateItem($history = 1) {
      global $TRANSLATE;

      // Reset cache for the edited translations
      $formFk = PluginFormcreatorForm::getForeignKeyField();
      $domain = PluginFormcreatorForm::getTranslationDomain($this->fields['name'], $this->fields[$formFk]);
      $TRANSLATE->clearCache($domain, $this->fields['name']);
   }

   public function pre_deleteItem() {
      // Delete translation file
      $file = PluginFormcreatorForm::getTranslationFile(
         $this->fields[PluginFormcreatorForm::getForeignKeyField()],
         $this->fields['name']
      );
      if (file_exists($file)) {
         return unlink($file);
      }
      return true;
   }

   public function massDeleteTranslations($post) {
      global $TRANSLATE;

      $form = new PluginFormcreatorForm();
      if (!$form->getFromDB($this->fields['plugin_formcreator_forms_id'])) {
         return;
      }
      $language = $this->fields['name'];
      $translations = $form->getTranslations($language);
      foreach (array_keys($translations) as $original) {
         $id = PluginFormcreatorTranslation::getTranslatableStringId($original);
         if (($post['plugin_formcreator_translation'][$id] ?? null) === '1') {
            unset($translations[$original]);
         }
      }
      if ($form->setTranslations($language, $translations)) {
         $TRANSLATE->clearCache(PluginFormcreatorForm::getTranslationDomain($form->getID(), $language), $language);
      } else {
         Session::addMessageAfterRedirect(__('Error on executing the action'), false, ERROR);
      }
   }

   public function showForm($ID, $options = []) {
      if (!$this->isNewID($ID)) {
         if (!$this->getFromDB($ID)) {
            return false;
         }
         $item = new PluginFormcreatorForm();
         $item->getFromDB($this->fields[PluginFormcreatorForm::getForeignKeyField()]);
      } else {
         $this->getEmpty();
         if (!isset($options['parent']) || empty($options['parent'])) {
            return false;
         }
         $this->fields[PluginFormcreatorForm::getForeignKeyField()] = $options['parent']->getID();
         $item = $options['parent'];
      }
      $languages = Language::getLanguages();
      $rows = $this->find([PluginFormcreatorForm::getForeignKeyField() => $item->getID()]);
      foreach ($rows as $row) {
         if ($row['name'] != $this->fields['name']) {
            unset($languages[$row['name']]);
         }
      }

      $form = [
         'action' => $this->getFormUrl(),
         'buttons' => [
            $this->canUpdateItem() ? [
               'type' => 'submit',
               'name' => $this->isNewID($ID) ? 'add' : 'update',
               'value' => $this->isNewID($ID) ? __('Add') : __('Update'),
               'class' => 'btn btn-secondary'
            ] : [],
            !$this->isNewID($ID) && self::canPurge() ? [
               'type' => 'submit',
               'name' => 'purge',
               'value' => __('Delete permanently'),
               'class' => 'btn btn-danger'
            ] : [],
         ],
         'content' => [
            $this->getTypeName() => [
               'visible' => true,
               'inputs' => [
                  __('Name') => [
                     'type' => 'select',
                     'name' => 'name',
                     'values' => $languages,
                     'value' => $this->fields['name'],
                     !$this->isNewID($ID) ? "disabled" : "" => true,
                     'col_lg' => 12,
                     'col_md' => 12,
                  ],
                  __('Comment') => [
                     'type' => 'textarea',
                     'name' => 'comment',
                     'value' => $this->fields['comment'],
                     'col_lg' => 12,
                     'col_md' => 12,
                  ],
                  [
                     'type' => 'hidden',
                     'name' => PluginFormcreatorForm::getForeignKeyField(),
                     'value' => $item->getID(),
                  ],
               ]
            ]
         ]
      ];
      renderTwigForm($form, '', $this->fields);
      return true;
   }

   public function showTranslationEditor(string $id = ''): void {
      $inputs = PluginFormcreatorTranslation::getEditorInputs($this, $id);
      if (!$inputs) {
         if ($id !== '') {
            http_response_code(404);
            return;
         }
         echo '<p class="mb-0">' . __('No more string to translate', 'formcreator') . '</p>';
         return;
      }

      $inputs[] = [
         'type' => 'hidden',
         'name' => self::getForeignKeyField(),
         'value' => $this->getID(),
      ];
      $twig = Twig::load(GLPI_ROOT . '/templates', false);
      $twig->getLoader()->addPath(dirname(__DIR__) . '/templates', 'formcreator');
      echo $twig->render('@formcreator/translationEditor.twig', [
         'action' => Plugin::getWebDir('formcreator') . '/ajax/translation.php',
         'inputs' => $inputs,
         'csrf_token' => $_SESSION['_glpi_csrf_token'],
      ]);
   }

   public function showTranslations() {
      $form = new PluginFormcreatorForm();
      if (!$form->getFromDB($this->fields[PluginFormcreatorForm::getForeignKeyField()])) {
         return;
      }

      $languageId = $this->getID();
      $tableId = 'plugin-formcreator-translations-' . $languageId;
      $canEdit = self::canUpdate() && $this->canUpdateItem();
      if ($canEdit) {
         echo '<div class="mb-3">'
            . '<button type="button" class="btn btn-primary" onclick="plugin_formcreator.openTranslationEditor(' . $languageId . ')">'
            . '<i class="fas fa-plus me-2" aria-hidden="true"></i>' . __('New translation', 'formcreator')
            . '</button></div>'
            . '<div class="modal fade" id="' . $tableId . '-editor" tabindex="-1" aria-labelledby="' . $tableId . '-title">'
            . '<div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">'
            . '<div class="modal-header"><h2 class="modal-title fs-5" id="' . $tableId . '-title">'
            . __('Translation', 'formcreator') . '</h2>'
            . '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="' . htmlspecialchars(__('Close'), ENT_QUOTES, 'UTF-8') . '"></button>'
            . '</div><div class="modal-body"></div></div></div></div>';
      }

      $translations = $form->getTranslations($this->fields['name']);
      if (!$translations) {
         echo '<p class="mb-0">' . __('No translation found', 'formcreator') . '</p>';
         return;
      }

      $rows = [];
      $selection = [];
      foreach ($translations as $original => $translated) {
         $id = PluginFormcreatorTranslation::getTranslatableStringId($original);
         $row = [];
         foreach ([$original, $translated] as $value) {
            $preview = htmlspecialchars(Html::entity_decode_deep(Html::clean($value)), ENT_QUOTES, 'UTF-8');
            $row[] = $canEdit
               ? '<a href="#" onclick="plugin_formcreator.openTranslationEditor(' . $languageId . ', &quot;' . $id . '&quot;); return false;">' . $preview . '</a>'
               : $preview;
         }
         $rows[$id] = $row;
         $selection[$id] = 'plugin_formcreator_translation[' . $id . ']';
      }

      $table = [
         'id' => $tableId,
         'fields' => [__('Original string', 'formcreator'), __('Translation', 'formcreator')],
         'values' => $rows,
         'search' => true,
         'search_placeholder' => __('Filter list', 'formcreator'),
         'show_export' => false,
      ];
      if ($canEdit) {
         $table['massive_action'] = $selection;
         $confirmation = htmlspecialchars(
            Html::getConfirmationOnActionScript(__('Do you want to delete the selected items?', 'formcreator')),
            ENT_QUOTES,
            'UTF-8'
         );
         echo '<form method="post" id="' . $tableId . '-delete" action="' . self::getFormURL() . '" onsubmit="' . $confirmation . '">'
            . Html::hidden('id', ['value' => $languageId])
            . Html::hidden('delete', ['value' => 1]);
         Html::closeForm();
         echo Html::scriptBlock("plugin_formcreator.bindTranslationActions('$tableId');");
      }
      renderTwigTemplate('table.twig', $table);
   }

   public static function showForForm(CommonDBTM $item, $withtemplate = '') {
      global $DB;

      $canedit = $item->can($item->getID(), UPDATE);

      if ($canedit) {
         $formId = $item->getID();
         echo "<div class='mb-3'>" .
            "<button type='button' class='btn btn-primary' onclick='plugin_formcreator.createLanguage($formId);'>" . __('Add a new language', 'formcreator') .
            "</button></div>";
         echo '<div id="plugin_formcreator_formLanguage"></div>';
      }

      $iterator = $DB->request([
         'FROM'   => self::getTable(),
         'WHERE'  => [
            'plugin_formcreator_forms_id'  => $item->getID(),
         ],
         'ORDER'  => ['name ASC']
      ]);
      $massContainerId = 'plugin-formcreator-languages-' . $item->getID();
      if ($canedit && count($iterator)) {
         $massiveactionparams = [
            'container' => $massContainerId,
            'is_deleted' => false,
            'display_arrow' => false,
         ];
         Html::showMassiveActions($massiveactionparams);
      }
      $values = [];
      $massive_action = [];
      while ($data = $iterator->next()) {
         $id = $data['id'];
         $url = PluginFormcreatorForm_Language::getFormURLWithID($id);
         $values[] = ['<a href="' . $url . '">' . Dropdown::getLanguageName($data['name']) . '</a>'];
         $massive_action[] = sprintf('item[%s][%s]', __CLASS__, $id);
      }

      $table = [
         'id' => $massContainerId,
         'fields' => [__('Language')],
         'values' => $values,
         'show_export' => false,
      ];
      if ($canedit && $massive_action) {
         $table['massive_action'] = $massive_action;
      }
      renderTwigTemplate('table.twig', $table);
      return true;
   }

   public function getForbiddenStandardMassiveAction() {
      return [
         'update', 'clone', 'add_note',
      ];
   }

   public static function countItemsToImport(array $input) : int {
      return 1;
   }

   public function deleteObsoleteItems(CommonDBTM $container, array $exclude) : bool {
      $keepCriteria = [
         self::$items_id => $container->getID(),
      ];
      if (count($exclude) > 0) {
         $keepCriteria[] = ['NOT' => ['id' => $exclude]];
      }
      return $this->deleteByCriteria($keepCriteria);
   }

   public static function import(PluginFormcreatorLinker $linker, $input = [], $containerId = 0) {
      global $DB;

      if (!isset($input['uuid']) && !isset($input['id'])) {
         throw new ImportFailureException(sprintf('UUID or ID is mandatory for %1$s', static::getTypeName(1)));
      }

      // restore key and FK
      $formFk = PluginFormcreatorForm::getForeignKeyField();
      $input[$formFk]        = $containerId;

      $item = new self();
      // Find an existing section to update, only if an UUID is available
      $itemId = false;
       /** @var string $idKey key to use as ID (id or uuid) */
       $idKey = 'id';
      if (isset($input['uuid'])) {
         // Try to find an existing item to update
         $idKey = 'uuid';
         $itemId = plugin_formcreator_getFromDBByField(
           $item,
           'uuid',
           $input['uuid']
         );
      }

      // Escape text fields
      foreach (['name'] as $key) {
         $input[$key] = $DB->escape($input[$key]);
      }

      // Add or update form language
      $originalId = $input[$idKey];
      if ($itemId !== false) {
         $input['id'] = $itemId;
         $item->update($input);
      } else {
         unset($input['id']);
         $item->useAutomaticOrdering = false;
         $itemId = $item->add($input);
      }
      if ($itemId === false) {
         $typeName = strtolower(self::getTypeName());
         throw new ImportFailureException(sprintf(__('Failed to add or update the %1$s %2$s', 'formceator'), $typeName, $input['name']));
      }

      // add the form language to the linker
      $linker->addObject($originalId, $item);

      $form = new PluginFormcreatorForm();
      $form->getFromDB($input[$formFk]);
      $translations = $input['_strings'] ?? [];
      $form->setTranslations($input['name'], $translations);

      return $itemId;
   }

   public function export(bool $remove_uuid = false) : array {
      if ($this->isNewItem()) {
         throw new ExportFailureException(sprintf(__('Cannot export an empty object: %s', 'formcreator'), $this->getTypeName()));
      }

      $export = $this->fields;

      // remove key and fk
      $formFk = PluginFormcreatorForm::getForeignKeyField();
      unset($export[$formFk]);

      // remove ID or UUID
      $idToRemove = 'id';
      if ($remove_uuid) {
         $idToRemove = 'uuid';
      }
      unset($export[$idToRemove]);

      $form = new PluginFormcreatorForm();
      $form->getFromDB($this->fields[$formFk]);
      $export['_strings'] = $form->getTranslations($this->fields['name']);

      return $export;
   }
}
