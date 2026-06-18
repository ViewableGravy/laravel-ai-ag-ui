import { fetchServerSentEvents, useChat } from '@tanstack/ai-react';
import { useRef, useState, useEffect } from 'react';
import './ChatInterface.css';

function useTheme() {
  const [theme, setTheme] = useState<'light' | 'dark'>(() => {
    const stored = localStorage.getItem('ag-ui-theme');
    if (stored === 'light' || stored === 'dark') return stored;
    return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  });

  useEffect(() => {
    document.documentElement.setAttribute('data-theme', theme);
    localStorage.setItem('ag-ui-theme', theme);
  }, [theme]);

  const toggle = () => setTheme((t) => (t === 'light' ? 'dark' : 'light'));

  return { theme, toggle };
}

export function ChatInterface() {
  const { messages, sendMessage, isLoading, stop } = useChat({
    connection: fetchServerSentEvents(
      'http://localhost:80/api/ag-ui/chat',
    ),
    forwardedProps: {
      model: 'Qwen3.6-35B-A3B',
    },
  })

  const inputRef = useRef<HTMLInputElement>(null)
  const { theme, toggle } = useTheme()

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault()
    const input = inputRef.current
    if (!input?.value.trim()) return
    sendMessage(input.value)
    input.value = ''
  }

  return (
    <div className="chat-container">
      {/* Header */}
      <header className="chat-header">
        <h1>AG-UI Chat</h1>
        <button
          className="theme-toggle"
          onClick={toggle}
          aria-label={`Switch to ${theme === 'light' ? 'dark' : 'light'} mode`}
        >
          {theme === 'light' ? '🌙 Dark' : '☀️ Light'}
        </button>
      </header>

      {/* Messages */}
      <div className="messages-area">
        {messages.map((msg) => (
          <div key={msg.id} className={`message ${msg.role}`}>
            <div className="message-role">{msg.role}</div>
            <div className="message-bubble">
              {/* Render parts (text, thinking, tool-calls) */}
              {msg.parts?.map((part, i) => {
                if (part.type === 'text') {
                  return (
                    <div key={i} style={{ whiteSpace: 'pre-wrap', wordBreak: 'break-word' }}>
                      {part.content}
                    </div>
                  )
                }
                if (part.type === 'thinking') {
                  return (
                    <details key={i} className="thinking-details">
                      <summary className="thinking-summary">
                        🤔 Thinking...
                      </summary>
                      <div className="thinking-content">
                        {part.content}
                      </div>
                    </details>
                  )
                }
                if (part.type === 'tool-call') {
                  return (
                    <details key={i} className="tool-details">
                      <summary className="tool-summary">
                        🔧 Tool: {part.name}
                      </summary>
                      <div className="tool-content">
                        <div><strong>Arguments:</strong> {JSON.stringify(part.args, null, 2)}</div>
                        {part.result !== undefined && (
                          <div style={{ marginTop: 4 }}><strong>Result:</strong> {JSON.stringify(part.result, null, 2)}</div>
                        )}
                      </div>
                    </details>
                  )
                }
                return null
              })}

              {/* Fallback: raw content */}
              {(!msg.parts || msg.parts.length === 0) && msg.content && (
                <div style={{ whiteSpace: 'pre-wrap', wordBreak: 'break-word' }}>{msg.content}</div>
              )}
            </div>
          </div>
        ))}

        {/* Streaming indicator */}
        {isLoading && (
          <div className="streaming-indicator">
            <span>Streaming</span>
            <span className="streaming-dots">
              <span></span>
              <span></span>
              <span></span>
            </span>
          </div>
        )}
      </div>

      {/* Input area */}
      <div className="input-area">
        <form className="input-form" onSubmit={handleSubmit}>
          <input
            ref={inputRef}
            type="text"
            placeholder="Send a message..."
            disabled={isLoading}
          />
          <button
            type="submit"
            className="send-button"
            disabled={isLoading}
          >
            Send
          </button>
          {isLoading && (
            <button
              type="button"
              className="stop-button"
              onClick={() => stop()}
            >
              Stop
            </button>
          )}
        </form>
      </div>
    </div>
  )
}
