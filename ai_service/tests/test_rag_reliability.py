import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

import rag
import rag_api


class RagReliabilityTests(unittest.TestCase):
    def test_long_markdown_paragraph_is_split_with_overlap(self):
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory) / "policy.md"
            path.write_text("# Policy\n\n## Cancellation\n\n" + " ".join([f"word{i}" for i in range(100)]), encoding="utf-8")

            chunks = rag._markdown_chunks(path, max_words=40, overlap_words=10)

        self.assertGreater(len(chunks), 2)
        self.assertTrue(all(chunk["source"] == "policy.md" for chunk in chunks))
        self.assertTrue(all("Cancellation" in chunk["text"] for chunk in chunks))

    def test_empty_knowledge_directory_returns_zero_and_retrieves_nothing(self):
        with tempfile.TemporaryDirectory() as directory:
            original = rag.KB_DIR
            rag.KB_DIR = Path(directory)
            try:
                count = rag.load_kb()
                hits = rag.retrieve("cancellation policy", k=4)
            finally:
                rag.KB_DIR = original

        self.assertEqual(count, 0)
        self.assertEqual(hits, [])

    def test_irrelevant_history_is_discarded_for_active_routes(self):
        history = [
            rag_api.Turn(role="user", content="Assalam-o-Alaikum"),
            rag_api.Turn(role="assistant", content="Wa-Alaikum-Assalam!"),
            rag_api.Turn(role="user", content="What is the current date and time?"),
            rag_api.Turn(role="assistant", content="It is unavailable."),
        ]

        retained = rag_api.relevant_history("Show active bus routes", history)

        self.assertEqual(retained, [])

    def test_relevant_route_follow_up_reuses_previous_route_context(self):
        history = [
            rag_api.Turn(role="user", content="Show buses from Karachi to Lahore tomorrow"),
            rag_api.Turn(role="assistant", content="Here are the matching buses."),
        ]

        retained = rag_api.relevant_history("What are their fares?", history, ["pricing"])

        self.assertTrue(retained)

    def test_greetings_have_current_message_priority(self):
        for message in ["Assalamoalikum", "Hello", "Hi", "Hey, how are you?", "Good morning"]:
            with self.subTest(message=message):
                intents = rag.classify_intents(message)
                self.assertEqual(intents[0]["intent"], "greeting")

    def test_general_questions_are_not_support_intents(self):
        for message in [
            "What is artificial intelligence?",
            "What is the difference between AI and machine learning?",
            "Tell me something interesting.",
            "Can you explain how computers work?",
            "What is your name?",
            "How is your day going?",
        ]:
            with self.subTest(message=message):
                intents = rag.classify_intents(message)
                self.assertIn(intents[0]["intent"], {"general_question", "general_conversation"})

    def test_company_owner_questions_are_classified_for_knowledge_retrieval(self):
        for message in [
            "Who is the owner of this?",
            "Who owns AllRide?",
            "Who founded AllRide?",
        ]:
            with self.subTest(message=message):
                self.assertEqual(rag.classify_intents(message)[0]["intent"], "company_info")

    def test_roman_urdu_and_acknowledgements(self):
        cases = {
            "Assalamoalikum, kese ho?": "greeting",
            "Main theek hoon, aap sunao?": "general_conversation",
            "Shukriya, bohat acha jawab tha.": "thanks",
            "Allah Hafiz": "goodbye",
            "Okay": "acknowledgement",
            "Mujhe AI ke bare mein batao.": "general_question",
        }
        for message, expected in cases.items():
            with self.subTest(message=message):
                self.assertEqual(rag.classify_intents(message)[0]["intent"], expected)

    def test_tomorrow_bus_queries_are_not_complaints(self):
        cases = [
            "Which buses are available tomorrow?",
            "What buses are available for tomorrow?",
            "Show available buses tomorrow",
            "What buses are available tomorrow from Karachi to Lahore?",
        ]
        for message in cases:
            with self.subTest(message=message):
                intents = rag.classify_intents(message)
                labels = {item['intent'] for item in intents}
                self.assertTrue(labels.intersection({'schedule', 'route_search'}))
                self.assertNotIn('complaint_report', labels)

    def test_single_word_support_messages_only_request_clarification(self):
        for message in ["Refund", "Complaint", "Payment", "Bus", "Bad", "I have an issue"]:
            with self.subTest(message=message):
                self.assertEqual(rag.classify_intents(message)[0]["intent"], "clarification")

    def test_complaint_procedure_is_not_an_incident(self):
        self.assertNotEqual(rag.classify_intents("What is the complaint procedure?")[0]["intent"], "complaint_report")
        self.assertEqual(rag.classify_intents("I want to complain")[0]["intent"], "complaint_report")

    def test_support_queries_remain_support_intents(self):
        cases = {
            "Kal Karachi se Lahore ki bus available hai?": "schedule",
            "What is my booking status?": "booking",
            "Is my payment successful?": "payment",
            "How much does the ticket cost?": "pricing",
            "What is the cancellation policy?": "cancellation",
        }
        for message, expected in cases.items():
            with self.subTest(message=message):
                self.assertEqual(rag.classify_intents(message)[0]["intent"], expected)

    def test_general_history_is_excluded_from_support_prompt_context(self):
        history = [
            rag_api.Turn(role="user", content="What is artificial intelligence?"),
            rag_api.Turn(role="assistant", content="AI is the ability of machines to perform tasks..."),
        ]

        retained = rag_api.relevant_history("What is machine learning?", history, ["general_question"])

        self.assertEqual(retained, [])

    def test_general_chat_skips_rag_and_support_facts(self):
        request = rag_api.ChatRequest(message="What is AI?", intents=["general_question"])
        with patch.object(rag_api, "SECRET", "test-secret"), patch.object(rag, "retrieve") as retrieve, patch.object(rag_api.llm, "complete", return_value="AI means artificial intelligence.") as complete:
            response = rag_api.chat(request, x_internal_secret="test-secret")

        retrieve.assert_not_called()
        complete.assert_called_once()
        self.assertEqual(response["sources"], [])

    def test_complaint_and_baggage_intents_are_semantically_classified(self):
        cases = {
            "I want to complain about the driver": "complaint_report",
            "The bus AC was not working": "complaint_report",
            "I was charged twice": "complaint_report",
            "What is the baggage allowance?": "baggage",
            "Yes submit it": "confirmation",
            "No don't submit it": "complaint_cancellation",
        }
        for message, expected in cases.items():
            with self.subTest(message=message):
                intents = rag.classify_intents(message)
                self.assertEqual(intents[0]["intent"], expected)

    def test_baggage_answer_is_deterministic_and_allride_specific(self):
        request = rag_api.ChatRequest(message="What is the baggage allowance?", intents=["baggage"])
        with patch.object(rag_api, "SECRET", "test-secret"):
            response = rag_api.chat(request, x_internal_secret="test-secret")
        self.assertIn("20 kg", response["answer"])
        self.assertIn("5 kg", response["answer"])
        self.assertNotIn("airline", response["answer"].lower())

    def test_support_chat_uses_rag_retrieval(self):
        request = rag_api.ChatRequest(message="What is the cancellation policy?", intents=["cancellation"])
        hit = {"title": "Cancellation", "text": "Policy text", "score": 0.9}
        with patch.object(rag_api, "SECRET", "test-secret"), patch.object(rag, "retrieve", return_value=[hit]) as retrieve, patch.object(rag_api.llm, "complete", return_value="Policy answer"):
            response = rag_api.chat(request, x_internal_secret="test-secret")

        retrieve.assert_called_once()
        self.assertIn("Cancellation", response["sources"])

    def test_company_info_chat_uses_rag_retrieval(self):
        request = rag_api.ChatRequest(message="Who is the owner of this?", intents=["company_info"])
        hit = {
            "title": "Company owner",
            "text": "AllRide is owned and run by Abdullah Khan, the Founder and CEO.",
            "score": 0.9,
        }
        with patch.object(rag_api, "SECRET", "test-secret"), patch.object(rag, "by_title", return_value=[hit]) as by_title, patch.object(rag, "retrieve") as retrieve, patch.object(rag_api.llm, "complete", return_value="AllRide is owned by Abdullah Khan.") as complete:
            response = rag_api.chat(request, x_internal_secret="test-secret")

        by_title.assert_called_once_with("Company owner")
        retrieve.assert_not_called()
        complete.assert_called_once()
        self.assertIn("Company owner", response["sources"])

    def test_support_chat_refuses_ungrounded_policy_answer(self):
        request = rag_api.ChatRequest(message="What is an unknown policy?", intents=["other_support"])
        with patch.object(rag_api, "SECRET", "test-secret"), patch.object(rag, "retrieve", return_value=[]), patch.object(rag_api.llm, "complete") as complete:
            response = rag_api.chat(request, x_internal_secret="test-secret")

        complete.assert_not_called()
        self.assertEqual(response["sources"], [])
        self.assertIn("verified AllRide answer", response["answer"])


if __name__ == "__main__":
    unittest.main()
