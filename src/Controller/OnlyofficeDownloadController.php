<?php

namespace Drupal\onlyoffice\Controller;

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

use Drupal\Component\Uuid\Uuid;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\onlyoffice\OnlyofficeAppConfig;
use Drupal\onlyoffice\OnlyofficeDocumentHelper;
use Drupal\onlyoffice\OnlyofficeUrlHelper;
use Drupal\user\Entity\User;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\Exception\FileNotFoundException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Returns responses for ONLYOFFICE Connector routes.
 */
class OnlyofficeDownloadController extends ControllerBase {

  /**
   * The entity repository.
   *
   * @var \Drupal\Core\Entity\EntityRepositoryInterface
   */
  protected $entityRepository;

  /**
   * Constructs a OnlyofficeCallbackController object.
   *
   * @param \Drupal\Core\Entity\EntityRepositoryInterface $entity_repository
   *   The entity repository.
   */
  public function __construct(
    EntityRepositoryInterface $entity_repository,
  ) {
    $this->entityRepository = $entity_repository;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
          $container->get('entity.repository'),
      );
  }

  /**
   * Method for processing download.
   */
  public function download($key, Request $request) {

    if ($tokenError = $this->verifyRequestToken($request)) {
      return $tokenError;
    }

    $linkParameters = OnlyofficeUrlHelper::decodeLinkToken('onlyoffice.download', $key);

    if (!$linkParameters || count($linkParameters) !== 2) {
      $this->getLogger('onlyoffice')->error('Invalid link key: @key.', ['@key' => $key]);
      return new JsonResponse(
        ['error' => 1, 'message' => 'Invalid link key: ' . $key . '.'],
        400
      );
    }

    $uuid = $linkParameters[0];
    $userId = $linkParameters[1];

    if (!$uuid || !Uuid::isValid($uuid)) {
      $this->getLogger('onlyoffice')->error('Invalid parameter UUID: @uuid.', ['@uuid' => $uuid]);
      return new JsonResponse(
        ['error' => 1, 'message' => 'Invalid parameter UUID: ' . $uuid . '.'],
        400
      );
    }

    $account = $this->entityTypeManager()->getStorage('user')->load($userId);
    $this->currentUser()->setAccount($account ?? User::getAnonymousUser());

    /** @var \Drupal\file\Entity\File $file */
    $file = $this->entityRepository->loadEntityByUuid('file', $uuid);

    if (!$file) {
      $this->getLogger('onlyoffice')->error('The targeted resource with UUID @uuid does not exist.', ['@uuid' => $uuid]);
      return new JsonResponse(
        [
          'error' => 1,
          'message' => 'The targeted resource with UUID ' . $uuid . ' does not exist.',
        ],
        404
      );
    }

    if (!$file->access('download')) {
      $this->getLogger('onlyoffice')->error(
        'Denied access to view @type %label.',
        ['@type' => $file->bundle(), '%label' => $file->label()]
      );
      return new JsonResponse(
        [
          'error' => 1,
          'message' => 'Denied access to view ' . $file->bundle() . ' ' . $file->label(),
        ],
        403
      );
    }

    try {
      // The file is served with the access of the user in the link key, so
      // shared caches must not keep it.
      return new BinaryFileResponse($file->getFileUri(), 200, [], FALSE);
    }
    catch (FileNotFoundException $e) {
      $this->getLogger('onlyoffice')->error(
        'The file for resource with UUID @uuid is not available: @message',
        ['@uuid' => $uuid, '@message' => $e->getMessage()]
      );
      return new JsonResponse(
        [
          'error' => 1,
          'message' => 'The file for resource with UUID ' . $uuid . ' is not available.',
        ],
        404
      );
    }
  }

  /**
   * Method for downloading empty document for connection check.
   */
  public function emptyFile(string $key, Request $request) {

    if ($tokenError = $this->verifyRequestToken($request)) {
      return $tokenError;
    }

    $linkParameters = OnlyofficeUrlHelper::decodeLinkToken('onlyoffice.empty_file', $key);

    if (!$linkParameters || $linkParameters[0] !== 'empty') {
      $this->getLogger('onlyoffice')->error('Invalid link key: @key.', ['@key' => $key]);
      return new JsonResponse(
        ['error' => 1, 'message' => 'Invalid link key: ' . $key . '.'],
        400
      );
    }

    return new BinaryFileResponse(OnlyofficeDocumentHelper::getNewTemplatePath('docx', 'default'), 200);
  }

  /**
   * Verify the token of the request from document editing service.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse|null
   *   The error response, or NULL if the token is valid or not required.
   */
  private function verifyRequestToken(Request $request) {
    if ($this->config('onlyoffice.settings')->get('doc_server_jwt')) {
      $jwtHeader = OnlyofficeAppConfig::getJwtHeader();
      $header = $request->headers->get($jwtHeader);
      $token = $header !== NULL ? substr($header, strlen("Bearer ")) : $header;

      if (empty($token)) {
        $this->getLogger('onlyoffice')->error('The request token is missing.');
        return new JsonResponse(
          ['error' => 1, 'message' => 'The request token is missing.'],
          401
        );
      }

      try {
        $claims = JWT::decode($token, new Key($this->config('onlyoffice.settings')->get('doc_server_jwt'), 'HS256'));

        if (!OnlyofficeAppConfig::isTokenForOperation($claims, 'download')) {
          throw new \UnexpectedValueException('The token is for another request.');
        }
      }
      catch (\Exception $e) {
        $this->getLogger('onlyoffice')->error('Invalid request token.');
        return new JsonResponse(
          ['error' => 1, 'message' => 'Invalid request token.'],
          401
        );
      }
    }

    return NULL;
  }

}
