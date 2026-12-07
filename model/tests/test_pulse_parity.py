"""The quarterly questions are asked by the ERP (``server/app/Support/CheckIns/
CheckInPulseQuestions.php``) and read by the model (``features.PULSE``): the two must
ask the same thing in the same words and code each answer the same way, or the model
reads an answer as another. Skipped when the server is not checked out alongside."""

from __future__ import annotations

import re
from pathlib import Path

import pytest

from synapse_ml.attrition import features

SERVER = Path(__file__).resolve().parents[2] / "server" / "app" / "Support" / "CheckIns" / "CheckInPulseQuestions.php"

pytestmark = pytest.mark.skipif(not SERVER.exists(), reason="the server is not checked out alongside the model")

# $question('job_security', 30, 'Do you feel …?', ['No', 'Yes']),
QUESTION = re.compile(r"\$question\('(\w+)',\s*(\d+),\s*'((?:[^'\\]|\\.)*)',\s*\[([^\]]*)\]\)")


def asked() -> dict[str, dict]:
    found = {}
    for key, survey, prompt, answers in QUESTION.findall(SERVER.read_text(encoding="utf-8")):
        found[key] = {
            "question": int(survey),
            "prompt": prompt.replace("\\'", "'"),
            "answers": re.findall(r"'([^']*)'", answers),
        }
    return found


def test_the_server_asks_exactly_the_model_s_questions_in_order():
    assert list(asked()) == features.PULSE_INPUTS


@pytest.mark.parametrize("key", features.PULSE_INPUTS)
def test_each_question_has_the_same_words_and_answer_codes(key):
    assert asked()[key] == features.PULSE[key]
