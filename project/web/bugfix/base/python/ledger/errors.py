"""Exceptions that map directly onto API error responses."""


class ApiError(Exception):
    def __init__(self, status: int, body: dict):
        super().__init__(status, body)
        self.status = status
        self.body = body


def not_found() -> ApiError:
    return ApiError(404, {"error": "not_found"})


def unauthenticated() -> ApiError:
    return ApiError(401, {"error": "unauthenticated"})


def bad_request() -> ApiError:
    return ApiError(400, {"error": "bad_request"})


def invalid_credentials() -> ApiError:
    return ApiError(401, {"error": "invalid_credentials"})


def validation_failed(fields: dict[str, str]) -> ApiError:
    return ApiError(422, {"error": "validation", "fields": fields})
