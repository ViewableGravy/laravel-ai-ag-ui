import { useChat } from '@tanstack/ai-react';
import { useRef } from 'react';
import { createChatOptions } from './chat/options';
import './ChatInterface.css';
import { useTheme } from './hooks/useTheme';

/***************************************************************************
 * COMPONENT START
 ***************************************************************************/
export function ChatInterface() {
  /***** STATE *****/
  const inputRef = useRef<HTMLInputElement>(null);

  /***** HOOKS *****/
  const { messages, sendMessage, isLoading, stop } = useChat(createChatOptions());
  const { theme, toggle } = useTheme();

  /***** FUNCTIONS *****/
  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    const input = inputRef.current;
    if (!input?.value.trim()) return;
    sendMessage(input.value);
    input.value = '';
  };

  /***** HELPER FUNCTIONS *****/
  function formatToolArguments(argumentsJson: string | undefined): string {
    if (!argumentsJson) {
      return '{}';
    }

    try {
      return JSON.stringify(JSON.parse(argumentsJson), null, 2);
    } catch {
      return argumentsJson;
    }
  }

  /***** RENDER *****/
  return (
    <div className="chat-container">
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

      <div className="messages-area">
        {messages.map((msg) => (
          <div key={msg.id} className={`message ${msg.role}`}>
            <div className="message-role">{msg.role}</div>
            <div className="message-bubble">
              {msg.parts?.map((part, i) => {
                if (part.type === 'text') {
                  return (
                    <div key={i} style={{ whiteSpace: 'pre-wrap', wordBreak: 'break-word' }}>
                      {part.content}
                    </div>
                  );
                }
                if (part.type === 'thinking') {
                  return (
                    <details key={i} className="thinking-details">
                      <summary className="thinking-summary">🤔 Thinking...</summary>
                      <div className="thinking-content">{part.content}</div>
                    </details>
                  );
                }
                if (part.type === 'tool-call') {
                  return (
                    <details key={i} className="tool-details">
                      <summary className="tool-summary">🔧 Tool: {part.name}</summary>
                      <div className="tool-content">
                        <div>
                          <strong>Arguments:</strong>{' '}
                          {formatToolArguments(part.arguments)}
                        </div>
                        {part.output !== undefined && (
                          <div style={{ marginTop: 4 }}>
                            <strong>Result:</strong> {JSON.stringify(part.output, null, 2)}
                          </div>
                        )}
                      </div>
                    </details>
                  );
                }
                return null;
              })}
            </div>
          </div>
        ))}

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

      <div className="input-area">
        <form className="input-form" onSubmit={handleSubmit}>
          <input
            ref={inputRef}
            type="text"
            placeholder="Send a message..."
            disabled={isLoading}
          />
          <button type="submit" className="send-button" disabled={isLoading}>
            Send
          </button>
          {isLoading && (
            <button type="button" className="stop-button" onClick={() => stop()}>
              Stop
            </button>
          )}
        </form>
      </div>
    </div>
  );
}
