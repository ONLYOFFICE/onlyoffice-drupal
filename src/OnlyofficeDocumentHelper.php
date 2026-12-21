<?php

namespace Drupal\onlyoffice;

/**
 * Copyright (c) Ascensio System SIA 2026.
 *
 * This program is free software; you can redistribute it and/or
 * modify it under the terms of the GNU General Public License
 * as published by the Free Software Foundation; either version 2
 * of the License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc.,
 * 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301, USA.
 */

use Drupal\Component\Utility\Crypt;
use Drupal\file\FileInterface;
use Drupal\media\Entity\Media;
use Firebase\JWT\JWT;

/**
 * Set of tools for working with documents.
 */
class OnlyofficeDocumentHelper {

  /**
   * Generates the document key of the file revision.
   *
   * Without the Docs secret, Docs opens the editing session of any key it is
   * given, so the key is signed with the site secret and can't be computed
   * from the file. The scope separates the sessions of the same revision, for
   * example the preview, which must not reveal the key of the editor.
   */
  public static function getEditingKey(FileInterface $file, string ...$scope): string {
    $parts = ['onlyoffice.document_key', $file->uuid(), (string) $file->getChangedTime(), ...$scope];

    return Crypt::hmacBase64(json_encode($parts), OnlyofficeUrlHelper::getSecret());
  }

  /**
   * Returns the extension of the document.
   */
  public static function getExtension($filename): string {
    return strtolower(pathinfo($filename, PATHINFO_EXTENSION));
  }

  /**
   * Returns the type of the document (word, cell, slide).
   */
  public static function getDocumentType($ext) {
    $format = OnlyofficeAppConfig::getSupportedFormats()[$ext] ?? NULL;
    if ($format) {
      return $format["type"];
    }

    return NULL;
  }

  /**
   * Returns a file path to a new document template.
   */
  public static function getNewTemplatePath(string $ext, string $language = 'en'): string {
    if (!in_array($ext, ['docx', 'xlsx', 'pptx', 'pdf'])) {
      throw new \Exception("Unsupported file type: " . $ext);
    }

    $templates = \Drupal::service('extension.list.module')->getPath('onlyoffice') . "/assets/document-templates";
    $path = $templates . "/" . static::getTemplateFolder($templates, $language) . "/new." . $ext;

    if (!file_exists($path)) {
      throw new \Exception("Template file not found: " . $path);
    }

    return $path;
  }

  /**
   * Returns the template folder for a Drupal language code.
   *
   * Folder names follow ONLYOFFICE's casing (en-GB, pt-BR, zh-TW), while
   * Drupal language codes are lowercase (en-gb, pt-br, zh-hant).
   */
  private static function getTemplateFolder(string $templates, string $language): string {
    $aliases = [
      'zh-hans' => 'zh',
      'zh-hant' => 'zh-tw',
      'nb' => 'no',
      'nn' => 'no',
      // Drupal's Serbian is Cyrillic; the "sr" templates are Latin.
      'sr' => 'sr-cyrl-rs',
      'sr-cyrl' => 'sr-cyrl-rs',
    ];

    $folders = [];
    foreach (glob($templates . '/*', GLOB_ONLYDIR) ?: [] as $folder) {
      $folders[strtolower(basename($folder))] = basename($folder);
    }

    $language = strtolower($language);
    $language = $aliases[$language] ?? $language;

    return $folders[$language] ?? $folders[explode('-', $language)[0]] ?? 'default';
  }

  /**
   * Returns true if the format is supported for editing, otherwise false.
   */
  public static function isEditable(Media $media) {
    $file = $media->get(static::getSourceFieldName($media))->entity;
    $extension = static::getExtension($file->getFilename());

    $format = OnlyofficeAppConfig::getSupportedFormats()[$extension] ?? NULL;

    return isset($format["edit"]) && $format["edit"];
  }

  /**
   * Get the source field name a media type.
   */
  public static function getSourceFieldName(Media $media) {
    // Make sure the bundle entity is loaded.
    if (!$media->bundle->entity) {
      // Try to load the media type entity.
      $media_type = \Drupal::entityTypeManager()
        ->getStorage('media_type')
        ->load($media->bundle());

      if (!$media_type) {
        throw new \Exception('Media type not found for bundle: ' . $media->bundle());
      }

      return $media->getSource()
        ->getSourceFieldDefinition($media_type)
        ->getName();
    }

    return $media->getSource()
      ->getSourceFieldDefinition($media->bundle->entity)
      ->getName();
  }

  /**
   * Returns the document configuration for the document editing service.
   */
  public static function createEditorConfig(
    $editor_type,
    $document_key,
    $document_title,
    $document_url,
    $document_info_owner,
    $document_info_uploaded,
    $document_permissions_edit,
    $editorConfig_callbackUrl,
    $editorConfig_mode,
    $editorConfig_lang,
    $editorConfig_user_id,
    $editorConfig_user_name,
    $editorConfig_customization_goback_url,
    $editor_width,
    $editor_height,
    $document_permissions_fillForms = FALSE,
    $show_submit = FALSE,
    bool $document_permissions_protect = TRUE,
  ) {

    $document_fileType = static::getExtension($document_title);

    $config = [
      'type' => $editor_type,
      'width' => $editor_width,
      'height' => $editor_height,
      'documentType' => static::getDocumentType($document_fileType),
      'document' => [
        'title' => $document_title,
        'url' => $document_url,
        'fileType' => $document_fileType,
        'key' => $document_key,
        'info' => [
          'owner' => $document_info_owner,
          'uploaded' => $document_info_uploaded,
        ],
        'permissions' => [
          'download' => TRUE,
          'edit' => $document_permissions_edit,
          'fillForms' => $document_permissions_fillForms,
          'protect' => $document_permissions_protect,
        ],
      ],
      'editorConfig' => [
        'callbackUrl' => $editorConfig_callbackUrl,
        'mode' => $editorConfig_mode,
        'lang' => $editorConfig_lang,
        'user' => [
          'id' => $editorConfig_user_id,
          'name' => $editorConfig_user_name,
        ],
        'customization' => [
          'goback' => [
            'url' => $editorConfig_customization_goback_url,
          ],
          'submitForm' => [
            'visible' => $show_submit,
            'resultMessage' => t("Your PDF form has been submitted. You can download your filled PDF form via context menu.")->render(),
          ],
        ],
      ],
    ];

    $options = \Drupal::config('onlyoffice.settings');

    if (!$options->get('chat')) {
      $config['document']['permissions']['chat'] = FALSE;
    }

    if ($options->get('compact_header')) {
      $config['editorConfig']['customization']['compactHeader'] = TRUE;
    }

    if ($options->get('feedback')) {
      $config['editorConfig']['customization']['feedback'] = TRUE;
    }

    if (!$options->get('help')) {
      $config['editorConfig']['customization']['help'] = FALSE;
    }

    if ($options->get('theme')) {
      $config['editorConfig']['customization']['uiTheme'] = $options->get('theme');
    }

    if (!$options->get('plugins')) {
      $config['editorConfig']['customization']['plugins'] = FALSE;
    }

    if (!$options->get('macros')) {
      $config['editorConfig']['customization']['macros'] = FALSE;
    }

    if ($options->get('doc_server_jwt')) {
      $token = JWT::encode($config, $options->get('doc_server_jwt'), 'HS256');
      $config["token"] = $token;
    }

    return $config;
  }

}
