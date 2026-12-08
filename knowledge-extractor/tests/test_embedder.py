import math
import os
import sys

os.environ["EMBEDDER_TOKEN"] = "secret"
os.environ["EMBEDDING_BACKEND"] = "fake"
os.environ["EMBEDDING_DIMENSIONS"] = "64"
sys.path.insert(0, os.path.join(os.path.dirname(__file__), ".."))

from fastapi.testclient import TestClient  # noqa: E402

import embedder  # noqa: E402

client = TestClient(embedder.app)
AUTH = {"Authorization": "Bearer secret"}


def cosine(a, b):
    return sum(x * y for x, y in zip(a, b))


def test_rejects_missing_or_wrong_token():
    assert client.post("/embed", json={"texts": ["a"]}).status_code == 401
    assert client.post("/embed", json={"texts": ["a"]}, headers={"Authorization": "Bearer nope"}).status_code == 401


def test_returns_normalized_vectors_with_configured_dimensions():
    response = client.post("/embed", json={"texts": ["sponsorship packages", "ticket pricing"]}, headers=AUTH)
    assert response.status_code == 200
    body = response.json()
    assert body["dimensions"] == 64 and len(body["embeddings"]) == 2
    for vector in body["embeddings"]:
        assert len(vector) == 64
        assert math.isclose(math.sqrt(sum(x * x for x in vector)), 1.0, rel_tol=1e-6)


def test_similar_texts_score_higher_than_unrelated_ones():
    texts = ["sponsorship packages for the event", "event sponsorship package pricing", "weather forecast tomorrow"]
    vectors = client.post("/embed", json={"texts": texts}, headers=AUTH).json()["embeddings"]
    assert cosine(vectors[0], vectors[1]) > cosine(vectors[0], vectors[2])


def test_handles_persian_text():
    vectors = client.post("/embed", json={"texts": ["بودجه رویداد ورزشی", "بودجه‌ریزی رویداد"]}, headers=AUTH).json()["embeddings"]
    assert len(vectors) == 2 and len(vectors[0]) == 64


def test_validates_input():
    assert client.post("/embed", json={"texts": []}, headers=AUTH).status_code == 422
    assert client.post("/embed", json={"texts": ["a"], "kind": "other"}, headers=AUTH).status_code == 422
    too_many = ["x"] * (embedder.MAX_TEXTS + 1)
    assert client.post("/embed", json={"texts": too_many}, headers=AUTH).status_code == 413


def test_health_is_public():
    assert client.get("/health").json()["status"] == "ok"
