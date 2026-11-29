"""White-box tests for rag_api.relevant_history (Task 2).

Each test name maps to a row in docs/testing/whitebox-testing-report.md.
rag/llm are stubbed so the function can be tested without the embedding model or database.
Run:  cd ai_service && python -m unittest tests.test_relevant_history_whitebox -v
"""
import sys
import types
import unittest

sys.modules.setdefault("rag", types.SimpleNamespace(load_kb=lambda *a, **k: 0))
sys.modules.setdefault("llm", types.SimpleNamespace())

import rag_api  # noqa: E402
from rag_api import Turn, relevant_history  # noqa: E402


def user(text):
    return Turn(role="user", content=text)


def bot(text):
    return Turn(role="assistant", content=text)


FOLLOW_UP = "what about the fare?"  # contains follow-up terms "what about", "fare"


class BasisPaths(unittest.TestCase):
    """TC-01..TC-06: one test per independent path (V(G) = 6)."""

    def test_TC01_P1_non_support_intent_returns_empty(self):
        self.assertEqual(relevant_history(FOLLOW_UP, [user("Lahore bus")], ["greeting"]), [])

    def test_TC02_P2_no_follow_up_term_returns_empty(self):
        self.assertEqual(relevant_history("hello there", [user("Lahore bus")]), [])

    def test_TC03_P3_empty_history_loop_zero_times(self):
        self.assertEqual(relevant_history(FOLLOW_UP, []), [])

    def test_TC04_P4_no_matching_user_turn(self):
        self.assertEqual(relevant_history(FOLLOW_UP, [bot("How can I help?")]), [])

    def test_TC05_P5_user_turn_is_last_returns_only_user(self):
        h = [user("Karachi to Lahore bus kal")]
        self.assertEqual(relevant_history(FOLLOW_UP, h), [h[0]])

    def test_TC06_P6_user_turn_followed_by_assistant_returns_pair(self):
        h = [user("Islamabad route tomorrow"), bot("Departs 9 AM.")]
        self.assertEqual(relevant_history(FOLLOW_UP, h), [h[0], h[1]])


class ConditionAndMCDC(unittest.TestCase):
    """TC-07..TC-10: extra cases so every atomic condition is both True and False (MC/DC)."""

    def test_TC07_C2_false_support_intent_continues(self):
        h = [user("Lahore bus")]
        self.assertEqual(relevant_history(FOLLOW_UP, h, ["booking", "greeting"]), [h[0]])

    def test_TC08_C1_false_empty_intent_list_continues(self):
        h = [user("Lahore bus")]
        self.assertEqual(relevant_history(FOLLOW_UP, h, []), [h[0]])

    def test_TC09_C6_false_user_turn_without_entity_skipped(self):
        self.assertEqual(relevant_history(FOLLOW_UP, [user("thanks a lot")]), [])

    def test_TC10_C8_false_next_turn_is_user_not_added(self):
        h = [user("Peshawar bus"), user("ok thanks")]
        self.assertEqual(relevant_history(FOLLOW_UP, h), [h[0]])


class LoopTesting(unittest.TestCase):
    """TC-11..TC-13: loop boundaries (0 covered by TC-03, 1 by TC-05)."""

    def test_TC11_loop_two_iterations_match_on_second(self):
        h = [user("Lahore bus"), bot("Yes, 3 buses.")]
        # iteration 1: index 1 (assistant) -> skip; iteration 2: index 0 -> match
        self.assertEqual(relevant_history("and their price?", h), [h[0], h[1]])

    def test_TC12_loop_max_six_turns_returns_latest_match(self):
        h = [user("Karachi bus"), bot("a"), user("Lahore bus"), bot("b"), user("ok"), bot("c")]
        self.assertEqual(relevant_history(FOLLOW_UP, h), [h[2], h[3]])

    def test_TC13_loop_full_scan_no_match(self):
        h = [user("hi"), bot("a"), user("ok"), bot("b"), user("thanks"), bot("c")]
        self.assertEqual(relevant_history(FOLLOW_UP, h), [])

    def test_TC16_loop_max_minus_one_five_iterations(self):
        h = [user("Lahore bus"), bot("a"), user("ok"), bot("b"), user("hi")]
        self.assertEqual(relevant_history(FOLLOW_UP, h), [h[0], h[1]])


class EdgeCases(unittest.TestCase):
    """TC-14..TC-15: case-insensitive matching (re.I)."""

    def test_TC14_uppercase_follow_up_term(self):
        h = [user("LAHORE BUS")]
        self.assertEqual(relevant_history("WHAT ABOUT THE FARE", h), [h[0]])

    def test_TC15_entity_must_be_whole_word(self):
        # "buses" does not match \bbus\b, "Lahori" does not match \bLahore\b
        self.assertEqual(relevant_history(FOLLOW_UP, [user("Lahori buses")]), [])


if __name__ == "__main__":
    unittest.main()
