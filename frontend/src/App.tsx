import { ChatInterface } from './ChatInterface'
import './App.css'

function App() {
  // Remount chat when client-tool wiring changes (useChat registers tools only once).
  return <ChatInterface key="client-tools-v1" />
}

export default App
