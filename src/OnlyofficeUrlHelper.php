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

use Drupal\Core\Link;
use Drupal\Core\Site\Settings;
use Drupal\Core\Url;
use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

/**
 * URL generation toolkit.
 */
class OnlyofficeUrlHelper {

  /**
   * Lifetime of the links to download documents, in seconds.
   */
  private const LINK_LIFETIME = 300;

  /**
   * Return URL to Document Editor.
   */
  public static function getEditorUrl(Media $media) {
    return Url::fromRoute('onlyoffice.editor', ['media' => $media->id()]);
  }

  /**
   * Return Link to Document Editor.
   */
  public static function getEditorLink(Media $media) {
    $title = t("View in ONLYOFFICE");

    if (OnlyofficeDocumentHelper::isEditable($media)) {
      $title = t("Edit in ONLYOFFICE");
    }

    return new Link(
          $title,
          Url::fromRoute('onlyoffice.editor', ['media' => $media->id()])
      );
  }

  /**
   * Return URL to callback for saving document.
   */
  public static function getCallbackUrl(Media $media) {
    // The document key ties the link to the version being edited, so that it
    // stops working once a new version is saved.
    $linkParameters = [
      $media->uuid(),
      \Drupal::currentUser()->id(),
      OnlyofficeDocumentHelper::getEditingKey($media->get(OnlyofficeDocumentHelper::getSourceFieldName($media))->entity),
    ];

    $key = static::createLinkToken('onlyoffice.callback', $linkParameters);

    $url = Url::fromRoute('onlyoffice.callback', ['key' => $key])->setAbsolute()->toString();

    return static::replaceSiteUrlToStorage($url);
  }

  /**
   * Return URL to callback for saving PDF form.
   */
  public static function getFormCallbackUrl(Media $media) {
    $linkParameters = [
      $media->uuid(),
      \Drupal::currentUser()->id(),
    ];

    $key = static::createLinkToken('onlyoffice_form.callback', $linkParameters);

    $url = Url::fromRoute('onlyoffice_form.callback', ['key' => $key])->setAbsolute()->toString();

    return static::replaceSiteUrlToStorage($url);
  }

  /**
   * Return URL to download document.
   */
  public static function getDownloadFileUrl(File $file) {
    $linkParameters = [
      $file->uuid(),
      \Drupal::currentUser()->getAccount()->id(),
    ];

    $key = static::createLinkToken('onlyoffice.download', $linkParameters, self::LINK_LIFETIME);

    $url = Url::fromRoute('onlyoffice.download', ['key' => $key])->setAbsolute()->toString();

    return static::replaceSiteUrlToStorage($url);
  }

  /**
   * Return URL to download empty document for connection check.
   */
  public static function getEmptyFileUrl() {
    $linkParameters = [
      'empty',
    ];

    $key = static::createLinkToken('onlyoffice.empty_file', $linkParameters, self::LINK_LIFETIME);

    $url = Url::fromRoute('onlyoffice.empty_file', ['key' => $key])->setAbsolute()->toString();

    return static::replaceSiteUrlToStorage($url);
  }

  /**
   * Return Document Server address for internal requests from Drupal.
   */
  public static function getDocumentServerInternalUrl() {
    $options = \Drupal::config('onlyoffice.settings');

    return $options->get('doc_server_internal_url') ?: $options->get('doc_server_url');
  }

  /**
   * Split the file URL Document Server gave into its path and query.
   *
   * The host is dropped, and the path of the Document Server address is
   * removed from the front, for OnlyofficeDocumentService::getFile().
   *
   * @return array{path: string, query: string}
   *   The path and the query of the file.
   *
   * @throws \UnexpectedValueException
   *   When the path has dot segments.
   */
  public static function splitFileUrl(string $url): array {
    $parts = parse_url($url) ?: [];
    $path = '/' . ltrim($parts['path'] ?? '', '/');

    if (static::hasDotSegments($path)) {
      throw new \UnexpectedValueException('The file URL has dot segments: ' . $url);
    }

    // Docs may give its address with another host or scheme, for example
    // behind a proxy, so only the path of the address is removed.
    $options = \Drupal::config('onlyoffice.settings');

    foreach ([$options->get('doc_server_url'), static::getDocumentServerInternalUrl()] as $base) {
      $prefix = rtrim((string) parse_url((string) $base, PHP_URL_PATH), '/');

      if ($prefix !== '' && ($path === $prefix || str_starts_with($path, $prefix . '/'))) {
        $path = '/' . ltrim(substr($path, strlen($prefix)), '/');
        break;
      }
    }

    return ['path' => $path, 'query' => $parts['query'] ?? ''];
  }

  /**
   * Check that the URL is under the public Document Server address.
   */
  public static function isDocumentServerUrl(string $url): bool {
    if (static::hasDotSegments((string) parse_url($url, PHP_URL_PATH))) {
      return FALSE;
    }

    $prefix = rtrim((string) \Drupal::config('onlyoffice.settings')->get('doc_server_url'), '/') . '/';

    return $prefix !== '/' && strncasecmp($url, $prefix, strlen($prefix)) === 0;
  }

  /**
   * Check whether the URL path has "." or ".." segments, encoded or not.
   */
  private static function hasDotSegments(string $path): bool {
    return (bool) preg_match('#(^|[/\\\\])\.{1,2}([/\\\\]|$)#', rawurldecode($path));
  }

  /**
   * Return Drupal address for internal requests from Document Server.
   */
  public static function getStorageUrl() {
    return (string) \Drupal::config('onlyoffice.settings')->get('storage_url');
  }

  /**
   * Replace Drupal address in the URL with the address for Document Server.
   */
  private static function replaceSiteUrlToStorage(string $url) {
    $to = rtrim(static::getStorageUrl(), '/');

    if ($to === '') {
      return $url;
    }

    $request = \Drupal::request();
    $from = rtrim($request->getSchemeAndHttpHost() . $request->getBasePath(), '/');

    if (strncasecmp($url, $from . '/', strlen($from) + 1) === 0) {
      $url = $to . substr($url, strlen($from));
    }

    return $url;
  }

  /**
   * Return URL to document in manager documents.
   */
  public static function getGoBackUrl(Media $media) {
    if ($media->getSource()->getPluginId() == 'onlyoffice_pdf_form') {
      return Url::fromRoute('entity.onlyoffice_form.collection')->setAbsolute()->toString();
    }

    $url = Url::fromRoute('entity.media.collection')->setAbsolute();

    if ($media->hasField('directory') && $media->get('directory')->getString()) {
      $url->setRouteParameter('directory', $media->get('directory')->getString());
    }

    return $url->toString();
  }

  /**
   * Create the link token with the parameters, expiring after the lifetime.
   *
   * The route of the link is signed into the token, so that the key of one
   * link is not accepted by another.
   */
  public static function createLinkToken(string $route, array $parameters, ?int $lifetime = NULL) {
    $payload = ['aud' => $route, 'params' => $parameters];

    if ($lifetime !== NULL) {
      $payload['exp'] = \Drupal::time()->getRequestTime() + $lifetime;
    }

    return JWT::encode($payload, static::getLinkSecret(), 'HS256');
  }

  /**
   * Return the parameters of the link token, or FALSE if it is not valid.
   */
  public static function decodeLinkToken(string $route, $token) {
    try {
      $payload = JWT::decode((string) $token, new Key(static::getLinkSecret(), 'HS256'));
    }
    catch (\Throwable $e) {
      return FALSE;
    }

    if (($payload->aud ?? NULL) !== $route) {
      return FALSE;
    }

    return \is_array($payload->params ?? NULL) ? $payload->params : FALSE;
  }

  /**
   * Return the secret for signing the links.
   */
  private static function getLinkSecret() {
    return Settings::getHashSalt() . \Drupal::service('private_key')->get();
  }

}
