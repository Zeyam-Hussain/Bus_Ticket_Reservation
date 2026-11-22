import unittest
from unittest.mock import patch

import httpx

import llm


class MockResponse:
    def __init__(self, status=200, payload=None):
        self.status_code = status
        self._payload = payload or {}

    def raise_for_status(self):
        if self.status_code >= 400:
            request = httpx.Request("POST", "https://example.test")
            response = httpx.Response(self.status_code, request=request)
            raise httpx.HTTPStatusError("error", request=request, response=response)

    def json(self):
        return self._payload


class ProviderFallbackTests(unittest.TestCase):
    def test_gemini_success_is_used_first(self):
        gemini = MockResponse(payload={"candidates": [{"content": {"parts": [{"text": "Verified answer"}]}}]})
        with (
            patch.object(llm, "GEMINI_API_KEY", "test-key"),
            patch.object(llm, "GEMINI_MODEL", "test-model"),
            patch.object(llm.httpx, "post", return_value=gemini) as post,
        ):
            answer = llm.complete("system", "prompt")

        self.assertEqual(answer, "Verified answer")
        self.assertEqual(post.call_count, 1)
        self.assertIn("generativelanguage.googleapis.com", post.call_args.args[0])

    def test_ollama_succeeds_after_gemini_failure(self):
        def post(_url, **_kwargs):
            if "generativelanguage.googleapis.com" in _url:
                raise httpx.ConnectError("connection failed")
            return MockResponse(payload={"message": {"content": "Ollama answer"}})

        with (
            patch.object(llm, "GEMINI_API_KEY", "test-key"),
            patch.object(llm.httpx, "post", side_effect=post),
        ):
            answer = llm.complete("system", "prompt")

        self.assertEqual(answer, "Ollama answer")

    def test_empty_gemini_response_falls_back_to_ollama(self):
        gemini = MockResponse(payload={"candidates": [{"content": {"parts": [{"text": "  "}]}}]})
        ollama = MockResponse(payload={"message": {"content": "Fallback answer"}})
        with (
            patch.object(llm, "GEMINI_API_KEY", "test-key"),
            patch.object(llm.httpx, "post", side_effect=[gemini, ollama]),
        ):
            answer = llm.complete("system", "prompt")

        self.assertEqual(answer, "Fallback answer")

    def test_both_providers_unavailable_raise_controlled_error(self):
        with (
            patch.object(llm, "GEMINI_API_KEY", "test-key"),
            patch.object(llm.httpx, "post", side_effect=httpx.ConnectError("connection failed")),
        ):
            with self.assertRaises(llm.ProviderUnavailable):
                llm.complete("system", "prompt")


if __name__ == "__main__":
    unittest.main()
