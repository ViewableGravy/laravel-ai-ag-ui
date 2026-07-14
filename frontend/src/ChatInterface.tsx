import { useChat } from '@tanstack/ai-react';
import { useRef } from 'react';
import { createChatOptions } from './chat/options';
import './ChatInterface.css';
import { useTheme } from './hooks/useTheme';
import { Message } from './Message';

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
        {messages.map((message) => (
          <Message key={message.id} message={message} />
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
            <button type="button" className="stop-button" onClick={stop}>
              Stop
            </button>
          )}
        </form>
      </div>
    </div>
  );
}
