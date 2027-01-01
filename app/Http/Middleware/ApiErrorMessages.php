<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApiErrorMessages
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $status = $response->getStatusCode();

        if (! $request->is('api', 'api/*') || $status < 400) {
            return $response;
        }

        $message = match ($status) {
            400 => 'The request is invalid.',
            401 => 'Please sign in to continue.',
            403 => 'You do not have permission to perform this action.',
            404 => 'The requested resource was not found.',
            405 => 'This request method is not allowed.',
            419 => 'Your session expired. Please sign in again.',
            422 => 'Please check the submitted fields.',
            429 => 'Too many requests. Please try again later.',
            default => $status >= 500
                ? 'Application error. Please contact the administrators.'
                : (Response::$statusTexts[$status] ?? 'The request could not be completed.'),
        };

        if ($request->isMethod('HEAD')) {
            $response->headers->set('X-Error-Message', $message);
            $response->setContent('');

            return $response;
        }

        $feedbackAction = $request->is('api/entries', 'api/entries/*')
            && in_array($request->method(), ['POST', 'PUT'], true);
        $data = (array) json_decode($response->getContent(), true);
        if ($status >= 500 || isset($data['exception']) || in_array($status, [404, 405], true)) {
            $data = [];
        } elseif (is_string($data['message'] ?? null) && filled($data['message'])) {
            if (! $feedbackAction) {
                return $response;
            }
            $message = $data['message'];
        }

        if ($feedbackAction) {
            $data['type'] = $status >= 500 ? 'error' : 'warning';
        }

        $response->headers->set('Content-Type', 'application/json');
        $response->setContent(json_encode(['message' => $message] + $data));

        return $response;
    }
}
