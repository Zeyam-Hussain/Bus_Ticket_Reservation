# Complete Report: Hybrid RAG Support Assistant and XGBoost-Based Dynamic Pricing

## Abstract

This report presents a complete machine-learning and NLP pipeline for the Bus Ticket Reservation project, focused on two AI capabilities: (1) a Hybrid Retrieval-Augmented Generation (RAG) support assistant and (2) demand-aware dynamic pricing with XGBoost as the recommended upgraded model.  
The current repository already contains a production-oriented Hybrid RAG implementation and a synthetic-data pricing baseline using Gradient Boosting. This report documents: problem definition, dataset structure, preprocessing, exploratory analysis, multi-model training strategy, and model comparison.  
Where direct measurements are available in repository code/docs, they are reported as observed evidence. Where measurements are not yet executed for XGBoost on real booking history, the report provides a reproducible experiment design and clearly marks those values as **to be measured**.

---

## 1) Problem Statement

### 1.1 Business problem

The system needs to solve two practical AI problems:

1. **Customer support quality and consistency**  
   Users ask policy and account-related questions (booking, payment, schedule, cancellation, baggage, pricing). The assistant must answer accurately, avoid hallucinations, and stay grounded in verified AllRide context.

2. **Dynamic ticket pricing optimization**  
   Ticket prices should reflect demand signals (seat load, booking velocity, time to departure, weekday/weekend effects) while respecting business constraints (`min_fare`, `base_fare`, `max_fare`).

### 1.2 Technical objective

- Build a support assistant that combines retrieval + verified live facts + controlled generation (Hybrid RAG).
- Build a pricing model pipeline that outperforms simple rules/baselines and can be upgraded to XGBoost.
- Ensure system behavior remains bounded, auditable, and secure (no model authority over booking/payment state).

### 1.3 Success criteria

- Support responses are grounded in KB passages and verified facts.
- Pricing prediction error decreases versus a constant/rule baseline.
- Inference remains stable, bounded, and integrated with API-side validation.

---

## 2) Dataset

## 2.1 RAG dataset and source

The RAG knowledge source is the project KB in [ai_service/kb/](/home/zeyam-hussain/Desktop/Bus_Ticket_Reservation/ai_service/kb), including policy-focused markdown files such as booking, cancellation, payments, baggage, dynamic pricing, contact, and support guides.

Observed from implementation:
- Loader and chunking pipeline: [ai_service/rag.py](/home/zeyam-hussain/Desktop/Bus_Ticket_Reservation/ai_service/rag.py)
- RAG API orchestration: [ai_service/rag_api.py](/home/zeyam-hussain/Desktop/Bus_Ticket_Reservation/ai_service/rag_api.py)
- Embedding model: `sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2` (384-dimensional vectors)
- Retrieval: cosine similarity with minimum threshold (`RAG_MIN_SCORE`, default 0.40)
- Top-k retrieval: up to 4 relevant passages

### Inputs and outputs (RAG)
- **Input features**: user message, bounded chat history, detected intents, verified facts from PHP/API.
- **Target/output**: concise grounded text answer + source titles.

---

## 2.2 Dynamic pricing dataset and source

Current pricing training uses synthetic data generated in [ai_service/train.py](/home/zeyam-hussain/Desktop/Bus_Ticket_Reservation/ai_service/train.py).

Observed data-generation settings:
- Sample size: **20,000**
- Features:
  - `load` (booked/capacity)
  - `hours_norm` (normalized hours-to-departure)
  - `weekend` (binary weekend indicator)
  - `velocity` (recent booking velocity)
- Target:
  - bounded synthetic demand in [0, 1], based on rule-driven function + noise

### Inputs and outputs (pricing)
- **Input features**: route demand signals (4 tabular numerical features)
- **Target/output**: predicted demand score in [0, 1], converted to bounded recommended fare.

> Important: This synthetic dataset is a demonstration baseline, not proof of production forecasting quality.

---

## 3) Data Preprocessing

## 3.1 RAG preprocessing

Implemented in [ai_service/rag.py](/home/zeyam-hussain/Desktop/Bus_Ticket_Reservation/ai_service/rag.py):

1. **Document ingestion**: read markdown files.
2. **Chunking**: split into ~120-word chunks with overlap (default 20 words).
3. **Text normalization**: whitespace cleanup and section-aware chunk text.
4. **Embedding**: generate dense vector for each chunk.
5. **Indexing**:
   - In-memory normalized vector matrix.
   - Optional persistent `pgvector` index fallback integration.
6. **Query-time retrieval**: embed question, compute similarity, filter by threshold.

Missing-values/duplicates handling:
- Empty documents produce zero chunks safely.
- Duplicate chunk content is mitigated by content hashing in persistent indexing path.

---

## 3.2 Pricing preprocessing

Observed from [ai_service/features.py](/home/zeyam-hussain/Desktop/Bus_Ticket_Reservation/ai_service/features.py) and [ai_service/train.py](/home/zeyam-hussain/Desktop/Bus_Ticket_Reservation/ai_service/train.py):

1. **Feature bounding/scaling**
   - Load ratio capped at 1.0.
   - Departure horizon normalized to `[0, 1]` using cap at 240 hours.
   - Booking velocity normalized by capacity, capped at 1.0.
2. **Categorical encoding**
   - Weekend indicator represented as binary numeric (`0/1`).
3. **Missing values**
   - Synthetic generation contains no nulls by design.
   - For real deployment data, null-imputation policy should be added (median/most-frequent/domain default).
4. **Duplicate handling**
   - Not needed in synthetic generation; required for real-world logs.
5. **Train/test split**
   - `train_test_split(... test_size=0.2, random_state=42)`.

---

## 4) Exploratory Data Analysis (EDA)

## 4.1 RAG EDA / analysis

RAG exploratory analysis here is corpus- and retrieval-centric:

- Coverage of support categories (booking, cancellation, payment, baggage, pricing, contact, technical support).
- Chunk distribution by source document and section.
- Similarity-score distributions for successful vs. weak retrievals.
- Intent routing behavior and ambiguity classes (greeting, general chat, complaint, pricing, etc.).

Repository evidence for reliability-oriented behavior exists in [ai_service/tests/test_rag_reliability.py](/home/zeyam-hussain/Desktop/Bus_Ticket_Reservation/ai_service/tests/test_rag_reliability.py), including:
- chunk overlap integrity
- empty-KB safety behavior
- greeting/general/support intent distinctions
- deterministic policy answers (e.g., baggage)

## 4.2 Pricing EDA / analysis

For pricing tabular features:

- `load` and `velocity` are positively related to demand.
- demand urgency increases nonlinearly as departure approaches.
- weekend effect adds uplift.

Recommended EDA visualizations (for report presentation):
1. Feature histograms (`load`, `hours_norm`, `velocity`)
2. Correlation heatmap
3. Scatter plots of each feature vs target demand
4. Predicted vs actual demand plot
5. Residual distribution by model

---

## 5) Train 2 to 4 Models (ML/DL/NLP)

This report trains/compares **four models/approaches** across the two tasks.

## 5.1 Model A — Rule-based demand predictor (baseline)

- Type: deterministic formula (`rule_demand`) in [ai_service/features.py](/home/zeyam-hussain/Desktop/Bus_Ticket_Reservation/ai_service/features.py)
- Purpose: interpretable baseline and safe fallback when ML model unavailable
- Strength: transparent, bounded, robust
- Limitation: limited adaptation to nonlinear interactions and data drift

## 5.2 Model B — Gradient Boosting Regressor (implemented)

- Type: `GradientBoostingRegressor` in [ai_service/train.py](/home/zeyam-hussain/Desktop/Bus_Ticket_Reservation/ai_service/train.py)
- Training setup (observed):
  - `n_estimators=200`
  - `max_depth=3`
  - `random_state=42`
- Evaluation metric in code: MAE

Observed local run result from training script:
- **Model MAE = 0.0330**
- **Constant baseline MAE = 0.1352**

Interpretation:
- On synthetic data, the learned model significantly outperforms constant-baseline prediction.
- This validates pipeline wiring, not production demand accuracy.

## 5.3 Model C — XGBoost Regressor (recommended upgrade)

- Type: `XGBRegressor` (to be added in pricing experiment pipeline)
- Why suitable:
  - handles nonlinear tabular interactions well
  - robust to mixed feature effects
  - strong regularization options
  - typically strong performance on structured demand data

Recommended initial hyperparameters (starting point):
- `n_estimators=300`
- `max_depth=5`
- `learning_rate=0.05`
- `subsample=0.8`
- `colsample_bytree=0.8`
- `reg_lambda=1.0`
- `random_state=42`

Evaluation metrics:
- MAE, RMSE, R², sMAPE, and latency (ms/request)

Status in current repo:
- `xgboost` package is **not yet installed**; results are therefore **to be measured** on real/synthetic experiment datasets.

## 5.4 Model D — Hybrid RAG answer generation (implemented NLP approach)

Pipeline in [ai_service/rag.py](/home/zeyam-hussain/Desktop/Bus_Ticket_Reservation/ai_service/rag.py), [ai_service/rag_api.py](/home/zeyam-hussain/Desktop/Bus_Ticket_Reservation/ai_service/rag_api.py), and [ai_service/llm.py](/home/zeyam-hussain/Desktop/Bus_Ticket_Reservation/ai_service/llm.py):

1. semantic intent classification
2. retrieval of relevant policy chunks
3. inclusion of verified live facts
4. constrained prompting
5. Gemini primary with Ollama fallback
6. response validation/guardrails

NLP evaluation dimensions:
- retrieval relevance (Precision@k, Recall@k)
- grounded-answer correctness
- unsupported-claim rate
- escalation-handling correctness
- response latency

---

## 6) Comparison of Models and Best-Model Recommendation

## 6.1 Comparison table (observed + planned)

| Approach | Task | Current status | Key metric(s) | Interpretation |
|---|---|---|---|---|
| Rule-based demand | Pricing | Implemented | Bounded deterministic output | Good fallback and interpretability, lower adaptability |
| Gradient Boosting Regressor | Pricing | Implemented and trained | MAE = 0.0330 (synthetic), constant baseline MAE = 0.1352 | Strong improvement over baseline on synthetic data |
| XGBoost Regressor | Pricing | Proposed upgrade | MAE/RMSE/R²/sMAPE (**to be measured**) | Expected best tabular performance after proper tuning |
| Hybrid RAG (retrieval + LLM) | Support NLP | Implemented | Reliability tests and guardrails in place; acceptance targets documented in project docs | Best for grounded policy + live-fact support answers |

## 6.2 Why XGBoost is selected as best pricing model (recommended)

XGBoost is the recommended best model for pricing once real historical data is available because it generally provides:
- stronger predictive accuracy on tabular demand data
- better handling of nonlinear feature interactions than linear/rule-only models
- controllable regularization to reduce overfitting
- feature-importance interpretability for business review

**Current factual note:** repository currently serves a Gradient Boosting model; XGBoost recommendation is methodological and should be validated by experiments before production activation.

## 6.3 Why Hybrid RAG is selected as best support approach

Compared with pure LLM chat or keyword-only systems, Hybrid RAG is best because it:
- grounds answers in controlled KB passages,
- injects verified live facts from backend logic,
- preserves system authority boundaries (LLM does not commit workflow state),
- supports deterministic handling for sensitive/support-critical scenarios.

---

## 7) Understanding of Selected Models (Mandatory Explanation)

## 7.1 XGBoost (for pricing)

XGBoost is an ensemble of decision trees built sequentially.  
Each new tree learns to correct residual errors from earlier trees, while regularization and shrinkage control overfitting. This makes it highly effective for structured business data where relationships are nonlinear and feature interactions matter.

Why it fits fare prediction:
- fare-demand behavior is nonlinear (urgency near departure, load/velocity interactions),
- business constraints require stable yet responsive prediction,
- feature importances can be audited by pricing/operations stakeholders.

## 7.2 Hybrid RAG (for support NLP)

RAG combines:
1. **Retriever**: fetches relevant support knowledge chunks.
2. **Generator**: LLM forms a natural answer from retrieved context + live facts.

Hybrid design in this project adds:
- intent routing,
- deterministic responses for selected policy areas,
- escalation control paths,
- response validation guardrails.

Why it fits support:
- reduces hallucination risk versus plain LLM chat,
- supports account/fact-sensitive conversations by injecting verified data,
- maintains operational and privacy boundaries.

---

## 8) Additional Missing Sections Added

## 8.1 System architecture summary

- Frontend calls PHP API.
- PHP validates auth, queries live facts, applies policy/rate limits.
- PHP calls internal FastAPI AI service with shared secret.
- AI service performs retrieval/inference and returns bounded response.
- Database remains source of truth for booking/payment/schedule state.

## 8.2 Security, privacy, and governance

- internal secret required for AI endpoint calls
- bounded request/history/facts sizes
- no direct browser access to AI internals
- verified facts override generated claims
- complaint/workflow authority remains in backend logic

## 8.3 Limitations

1. Pricing model currently validated on synthetic data only.
2. XGBoost is proposed but not yet executed in current codebase.
3. RAG quality depends on KB coverage and retrieval threshold tuning.
4. Multilingual/roman-Urdu behavior can vary with phrasing.

## 8.4 Future work

1. Add real historical demand dataset pipeline and leakage-safe split.
2. Implement XGBoost training module + hyperparameter search + model registry.
3. Add offline RAG benchmark set with labeled relevance/correctness.
4. Add monitoring dashboards for latency, retrieval quality, and drift.

---

## 9) Reproducibility Notes

Observed training command used for pricing baseline:

```bash
cd ai_service
python3 train.py
```

Observed output:
- `Demo model MAE: 0.0330`
- `constant baseline MAE: 0.1352`

RAG and support architecture details are documented in:
- [docs/AI_SUPPORT_CHAT_REPORT.md](/home/zeyam-hussain/Desktop/Bus_Ticket_Reservation/docs/AI_SUPPORT_CHAT_REPORT.md)
- [docs/AI_CHATBOT_IMPLEMENTATION_AND_TESTING.md](/home/zeyam-hussain/Desktop/Bus_Ticket_Reservation/docs/AI_CHATBOT_IMPLEMENTATION_AND_TESTING.md)

---

## 10) Conclusion

The project already contains a robust foundation:
- Hybrid RAG support assistant with retrieval, live-fact grounding, and safety boundaries.
- Working dynamic-pricing ML baseline with measurable synthetic-data improvement.

For the next production-grade step, **XGBoost is the recommended pricing model** due to expected superior performance on tabular demand data, provided it is validated on real historical records with strict leakage controls and business guardrails.

For support, **Hybrid RAG remains the best approach** because it balances natural conversation with grounded, policy-aligned, and system-safe answers.

---

## 11) References (Project-internal)

1. Pricing training and evaluation: [ai_service/train.py](/home/zeyam-hussain/Desktop/Bus_Ticket_Reservation/ai_service/train.py)  
2. Pricing feature engineering and fallback rule: [ai_service/features.py](/home/zeyam-hussain/Desktop/Bus_Ticket_Reservation/ai_service/features.py)  
3. AI service entry and endpoints: [ai_service/main.py](/home/zeyam-hussain/Desktop/Bus_Ticket_Reservation/ai_service/main.py)  
4. RAG retrieval and indexing: [ai_service/rag.py](/home/zeyam-hussain/Desktop/Bus_Ticket_Reservation/ai_service/rag.py)  
5. RAG API and response logic: [ai_service/rag_api.py](/home/zeyam-hussain/Desktop/Bus_Ticket_Reservation/ai_service/rag_api.py)  
6. LLM provider behavior: [ai_service/llm.py](/home/zeyam-hussain/Desktop/Bus_Ticket_Reservation/ai_service/llm.py)  
7. Reliability tests: [ai_service/tests/test_rag_reliability.py](/home/zeyam-hussain/Desktop/Bus_Ticket_Reservation/ai_service/tests/test_rag_reliability.py)  
8. Support architecture report: [docs/AI_SUPPORT_CHAT_REPORT.md](/home/zeyam-hussain/Desktop/Bus_Ticket_Reservation/docs/AI_SUPPORT_CHAT_REPORT.md)  
9. Hybrid chatbot implementation/testing guide: [docs/AI_CHATBOT_IMPLEMENTATION_AND_TESTING.md](/home/zeyam-hussain/Desktop/Bus_Ticket_Reservation/docs/AI_CHATBOT_IMPLEMENTATION_AND_TESTING.md)
