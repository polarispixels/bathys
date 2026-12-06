<?php

declare(strict_types=1);

namespace App\Http\Api;

use Bathys\Application\BookAlreadyInCatalog;
use Bathys\Application\BookNotFound;
use Bathys\Application\CategoryNameTaken;
use Bathys\Application\CategoryNotFound;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\OriginMismatchException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Turns any exception thrown under /api into the contract's error document.
 * Controllers throw and never build an error by hand.
 *
 * Laravel converts some exceptions (a failed forgery check becomes an
 * HttpException with the original as its "previous") before it asks us, so we
 * look at the whole chain.
 *
 * An unexpected failure answers 500 with no detail at all: no message, class,
 * file, or trace, whatever APP_DEBUG says. Laravel still reports it to the log.
 */
final class ApiErrorRenderer
{
    public function render(\Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api', 'api/*')) {
            return null;
        }

        if ($e instanceof InvalidDocument) {
            return JsonApiResponse::errors($e->errors(), $e->httpStatus());
        }

        if ($this->isAuthenticationFailure($e)) {
            return JsonApiResponse::errors([
                new ApiError(401, 'unauthenticated', 'Not signed in', 'Sign in to use the API.'),
            ], 401);
        }

        // A category missing from a book's list is rethrown by the controller as an InvalidDocument with
        // a pointer; one missing from the address (a rename or delete) has nothing to point at.
        if ($e instanceof BookNotFound || $e instanceof CategoryNotFound) {
            return $this->notFound($e->getMessage());
        }

        if ($e instanceof BookAlreadyInCatalog) {
            return JsonApiResponse::errors([
                new ApiError(409, 'book_already_in_catalog', 'Already in the catalog', $e->getMessage(), meta: ['existingBookId' => $e->existing()->id()->toString()]),
            ], 409);
        }

        if ($e instanceof CategoryNameTaken) {
            return JsonApiResponse::errors([
                new ApiError(409, 'category_name_taken', 'Name already used', $e->getMessage(), pointer: '/data/attributes/name'),
            ], 409);
        }

        if ($e instanceof NotFoundHttpException || $e instanceof MethodNotAllowedHttpException) {
            // No such address, or no such operation at it: either way, there is nothing there.
            return $this->notFound('There is nothing at this address.');
        }

        return JsonApiResponse::errors([
            new ApiError(500, 'server_error', 'Server error', 'Something went wrong on the server.'),
        ], 500);
    }

    private function notFound(string $detail): JsonResponse
    {
        return JsonApiResponse::errors([new ApiError(404, 'not_found', 'Not found', $detail)], 404);
    }

    private function isAuthenticationFailure(\Throwable $e): bool
    {
        for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof AuthenticationException
                || $cause instanceof TokenMismatchException
                || $cause instanceof OriginMismatchException) {
                return true;
            }
        }

        return false;
    }
}
