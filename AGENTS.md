# Sunny Figma implementation preferences

When the user provides a Figma URL for a Sunny Design Website screen:

- Resolve and inspect the selected node. If the URL points to another screen, use an existing code-to-Figma mapping to locate the intended screen and clearly call out the mismatch.
- Inspect the complete relevant screen flow, child frames, empty/loading/error/success states, drawers, dialogs, and prototype interactions before coding.
- Compare visible copy, buttons, inputs, icons, colors, typography, dimensions, spacing, and placement against the existing implementation. Reuse matching local assets and shared project components.
- Apply the design to the corresponding screen while preserving unrelated user changes and existing working behavior.
- Visually compare the running screen with Figma when access permits. If authentication or another blocker prevents comparison, say so and do not claim pixel-perfect verification.
- For unrelated repository edits, leave them untouched.

The user expects detailed Figma-to-code implementation with no intentional omissions across the relevant screen states.