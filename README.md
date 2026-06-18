# Laravel AI AG-UI Demo

TanStack AI (React) frontend -> Laravel (PHP/Sail) backend with AG-UI adapter -> local llamacpp server (Qwen3.6-35B-A3B).

## Quick Start

    bun run dev

This starts both services:
- **Backend**: Laravel Sail containers -> http://localhost:80
- **Frontend**: Vite dev server -> http://localhost:5173 (or :5174)

## Architecture

    Browser (Vite + React + TanStack AI)
      useChat({ connection: fetchServerSentEvents("http://localhost:80/api/ag-ui/chat") })
             |
             | POST RunAgentInput (AG-UI format)
             v
    Laravel Sail (container: laravel.test)
      POST /api/ag-ui/chat -> AgUiChatController
        -> ChatAgent::factory($toolInstances)->stream($userMessage)
        -> AgUiStreamAdapter maps laravel/ai stream events -> AG-UI events
        -> AgUiEncoder::streamedResponse() sends SSE
             |
             | OpenAI-compatible HTTP
             v
    llamacpp (host.docker.internal:8080)
      Model: Qwen3.6-35B-A3B

## Project Layout

    laravel-ai-ag-ui/
    |- package.json              "bun run dev" starts both
    |- backend/                  Laravel Sail project
    |  |- .env                   LLAMACPP_API_KEY, LLAMACPP_URL
    |  |- config/ai.php          Provider config (llamacpp -> deepseek driver)
    |  |- routes/api.php         POST /ag-ui/chat
    |  |- bootstrap/app.php      api: routing + CORS middleware
    |  |- app/
    |     |- Agents/ChatAgent.php              Agent + HasTools
    |     |- Http/Controllers/AgUiChatController.php
    |     |- Services/
    |     |  |- AgUiStreamAdapter.php   Event mapping (laravel/ai -> AG-UI)
    |     |  |- AgUiEncoder.php         SSE event encoding
    |     |  |- AgUiEventTransformer.php  Extract user message
    |     |- Tools/
    |        |- GetWeatherTool.php
    |        |- GetTimeTool.php
    |        |- CalculateTool.php
    |- frontend/                Vite + React + TanStack AI
       |- src/
          |- App.tsx            Entry: renders ChatInterface
          |- ChatInterface.tsx  Chat UI with useChat

## Key Files

### ChatAgent.php
Implements `Agent` & `HasTools` contracts with `Promptable` trait. Returns tool instances via `tools(): iterable`.

### AgUiStreamAdapter.php
Adapts laravel/ai stream events to AG-UI SSE events:
- StreamStart -> RUN_STARTED
- TextStart -> TEXT_MESSAGE_START
- TextDelta -> TEXT_MESSAGE_CONTENT
- TextEnd -> TEXT_MESSAGE_END
- ToolCall -> TOOL_CALL_START + TOOL_CALL_ARGS + TOOL_CALL_END
- ToolResult -> TOOL_CALL_RESULT
- StreamEnd -> RUN_FINISHED
- Error -> RUN_ERROR

### AgUiEncoder.php
Encodes AG-UI events to SSE wire format (`data: {json}\n\n`). Provides `streamedResponse()` wrapper that handles headers, CORS, and error trapping.

### AgUiEventTransformer.php
Extracts the latest user message text from AG-UI format messages (handles plain string and multipart content).

### Tools (GetWeatherTool, GetTimeTool, CalculateTool)
Each implements the `Tool` contract with `description()`, `handle(Request)`, and `schema(JsonSchema)` methods. Model parameters are typed via `$schema->string()->required()->description(...)`.

### ChatInterface.tsx
- useChat() + fetchServerSentEvents("http://localhost:80/api/ag-ui/chat")
- Renders UIMessage.parts: text, thinking, tool-call

## Verified

- [x] Full SSE stream: RUN_STARTED -> TEXT_MESSAGE_START -> CONTENT deltas -> TEXT_MESSAGE_END -> RUN_FINISHED
- [x] Qwen 35B responding from container
- [x] PHP timeout 120s (model loading)
- [x] Frontend TypeScript compiles
- [x] 'bun run dev' starts both services

## Pending

- [ ] Tool call streaming test: "What is the weather in Tokyo?"
- [ ] Multi-turn conversation test
- [ ] Client-side tool definition
- [ ] Reasoning/thinking event mapping (Qwen 35B has reasoning: on)
- [ ] CORS check between frontend port and backend port

## Configuration

| Variable              | Value                                      | File        |
|-----------------------|--------------------------------------------|-------------|
| LLAMACPP_API_KEY      | not-needed                                 | backend/.env |
| LLAMACPP_URL          | http://host.docker.internal:8080/v1        | backend/.env |
| Model                 | Qwen3.6-35B-A3B                            | AgUiChatController.php |
| Backend URL (FE)      | http://localhost:80/api/ag-ui/chat         | ChatInterface.tsx |

## Running Individually

    # Backend only
    cd backend && ./vendor/bin/sail up -d

    # Frontend only
    cd frontend && bun dev --port 5173

    # Test streaming
    curl -s -N http://localhost:80/api/ag-ui/chat \
      -H 'Content-Type: application/json' \
      -d '{"threadId":"t1","runId":"r1","messages":[{"id":"1","role":"user","content":"Say hi"}],"tools":[],"forwardedProps":{}}'

## Notes

- File edits must happen inside the container (use sail shell or docker compose exec)
- First request after cold start takes 30-120s for 35B model to load
- Guzzle was a required addition (openai-php uses PSR-18 discovery, none found without it)
